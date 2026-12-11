#!/usr/bin/env python3
"""Fine-tune v2: ImageNet ResNet18 -> full FER-2013 (28,709 faces).

Improvements over v1 (scripts/finetune_fer_resnet.py, 12k subset, ~49% val):
  * full dataset, stratified 80/10/10 train/val/test split (test never seen during training)
  * full-network fine-tune with AdamW + OneCycle LR + label smoothing
  * stronger augmentation (RandomResizedCrop, flip, rotation, RandomErasing)
  * test-time augmentation (horizontal flip) for the final report
  * per-class precision/recall/F1 + confusion matrix

Checkpoint format is identical to v1, so src/features/embedding.py loads it unchanged.
The new checkpoint replaces models/fer/resnet18_fer2013.pt only if its test accuracy
beats the previous model on the same test split (the old file is kept as *_v1.pt).

Usage:
  PYTHONPATH=. python -u scripts/finetune_fer_v2.py --epochs 20
"""

from __future__ import annotations

import argparse
import csv
import io
import json
import shutil
import time
import zipfile
from pathlib import Path

import numpy as np
import torch
import torch.nn as nn
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms

EMOTIONS = ["Angry", "Disgust", "Fear", "Happy", "Sad", "Surprise", "Neutral"]
ROOT = Path(__file__).resolve().parents[1]
SIZE = 64


def load_all(zip_path: Path) -> tuple[np.ndarray, np.ndarray]:
    xs, ys = [], []
    with zipfile.ZipFile(zip_path) as zf:
        name = [n for n in zf.namelist() if n.endswith(".csv")][0]
        with zf.open(name) as fh:
            for row in csv.DictReader(io.TextIOWrapper(fh, encoding="utf-8")):
                px = np.array(row["pixels"].split(), dtype=np.uint8)
                if px.size != 48 * 48:
                    continue
                xs.append(px.reshape(48, 48))
                ys.append(int(row["emotion"]))
    return np.stack(xs), np.array(ys, dtype=np.int64)


def stratified_split(y: np.ndarray, seed: int, val: float = 0.1, test: float = 0.1):
    rng = np.random.default_rng(seed)
    tr, va, te = [], [], []
    for c in np.unique(y):
        idx = np.where(y == c)[0]
        rng.shuffle(idx)
        n_te, n_va = int(round(len(idx) * test)), int(round(len(idx) * val))
        te += idx[:n_te].tolist()
        va += idx[n_te : n_te + n_va].tolist()
        tr += idx[n_te + n_va :].tolist()
    return np.array(tr), np.array(va), np.array(te)


class FaceSet(Dataset):
    def __init__(self, X: np.ndarray, y: np.ndarray, train: bool):
        self.X, self.y = X, y
        norm = [transforms.ToTensor(), transforms.Normalize([0.5], [0.5])]
        if train:
            self.tf = transforms.Compose(
                [
                    transforms.ToPILImage(),
                    transforms.RandomResizedCrop(SIZE, scale=(0.8, 1.0), ratio=(0.9, 1.1)),
                    transforms.RandomHorizontalFlip(),
                    transforms.RandomRotation(12),
                    transforms.ColorJitter(brightness=0.3, contrast=0.3),
                    *norm,
                    transforms.RandomErasing(p=0.4, scale=(0.02, 0.15)),
                ]
            )
        else:
            self.tf = transforms.Compose([transforms.ToPILImage(), transforms.Resize((SIZE, SIZE)), *norm])

    def __len__(self) -> int:
        return len(self.y)

    def __getitem__(self, i: int):
        x = self.tf(self.X[i]).repeat(3, 1, 1)
        return x, int(self.y[i])


def build_model() -> nn.Module:
    m = models.resnet18(weights=models.ResNet18_Weights.IMAGENET1K_V1)
    m.fc = nn.Sequential(nn.Dropout(0.3), nn.Linear(m.fc.in_features, len(EMOTIONS)))
    return m


def to_plain(model: nn.Module) -> dict:
    """Store fc as a plain Linear (fc.weight / fc.bias) so embedding.py loads it."""
    sd = {k: v.detach().cpu().clone() for k, v in model.state_dict().items()}
    sd["fc.weight"] = sd.pop("fc.1.weight")
    sd["fc.bias"] = sd.pop("fc.1.bias")
    return sd


@torch.no_grad()
def predict(model: nn.Module, loader: DataLoader, tta: bool = False) -> tuple[np.ndarray, np.ndarray]:
    model.eval()
    preds, ys = [], []
    for x, y in loader:
        logits = model(x)
        if tta:
            logits = logits.softmax(1) + model(torch.flip(x, dims=[3])).softmax(1)
        preds.append(logits.argmax(1).numpy())
        ys.append(y.numpy())
    return np.concatenate(preds), np.concatenate(ys)


def report(pred: np.ndarray, y: np.ndarray) -> dict:
    k = len(EMOTIONS)
    cm = np.zeros((k, k), dtype=int)
    for t, p in zip(y, pred):
        cm[t, p] += 1
    per = {}
    for i, name in enumerate(EMOTIONS):
        tp = cm[i, i]
        prec = tp / max(cm[:, i].sum(), 1)
        rec = tp / max(cm[i, :].sum(), 1)
        f1 = 2 * prec * rec / max(prec + rec, 1e-9)
        per[name] = {"precision": round(prec, 4), "recall": round(rec, 4), "f1": round(f1, 4), "support": int(cm[i].sum())}
    return {
        "accuracy": round(float((pred == y).mean()), 4),
        "macro_f1": round(float(np.mean([v["f1"] for v in per.values()])), 4),
        "per_class": per,
        "confusion_matrix": cm.tolist(),
        "labels": EMOTIONS,
    }


def load_ckpt_model(path: Path) -> nn.Module | None:
    if not path.is_file():
        return None
    payload = torch.load(path, map_location="cpu", weights_only=False)
    m = models.resnet18(weights=None)
    m.fc = nn.Linear(m.fc.in_features, len(EMOTIONS))
    m.load_state_dict(payload["model_state"])
    return m


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--zip", default=str(ROOT / "data/raw/fer2013/train.csv.zip"))
    ap.add_argument("--epochs", type=int, default=20)
    ap.add_argument("--batch-size", type=int, default=128)
    ap.add_argument("--lr", type=float, default=2e-3)
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--threads", type=int, default=12)
    ap.add_argument("--workers", type=int, default=4)
    ap.add_argument("--out", default=str(ROOT / "models/fer/resnet18_fer2013.pt"))
    ap.add_argument("--limit", type=int, default=0, help="debug: use only N faces")
    args = ap.parse_args()

    torch.manual_seed(args.seed)
    torch.set_num_threads(args.threads)

    t0 = time.time()
    X, y = load_all(Path(args.zip))
    if args.limit:
        X, y = X[: args.limit], y[: args.limit]
    tr, va, te = stratified_split(y, args.seed)
    print(f"Loaded {len(y)} faces in {time.time() - t0:.0f}s | train={len(tr)} val={len(va)} test={len(te)}", flush=True)
    print("Class counts:", {EMOTIONS[c]: int((y == c).sum()) for c in range(7)}, flush=True)

    mk = lambda idx, train: DataLoader(  # noqa: E731
        FaceSet(X[idx], y[idx], train),
        batch_size=args.batch_size,
        shuffle=train,
        num_workers=args.workers if train else 2,
        persistent_workers=train,
    )
    train_loader, val_loader, test_loader = mk(tr, True), mk(va, False), mk(te, False)

    # mild class weighting (sqrt inverse frequency): helps Disgust without wrecking Happy
    counts = np.bincount(y[tr], minlength=7).astype(float)
    w = torch.tensor((counts.sum() / (7 * counts)) ** 0.5, dtype=torch.float32)
    criterion = nn.CrossEntropyLoss(weight=w, label_smoothing=0.1)

    model = build_model()
    opt = torch.optim.AdamW(model.parameters(), lr=args.lr, weight_decay=5e-4)
    sched = torch.optim.lr_scheduler.OneCycleLR(
        opt, max_lr=args.lr, epochs=args.epochs, steps_per_epoch=len(train_loader), pct_start=0.2
    )

    history, best_val, best_state = [], -1.0, None
    for ep in range(1, args.epochs + 1):
        te0 = time.time()
        model.train()
        tot, correct, loss_sum = 0, 0, 0.0
        for xb, yb in train_loader:
            opt.zero_grad(set_to_none=True)
            logits = model(xb)
            loss = criterion(logits, yb)
            loss.backward()
            opt.step()
            sched.step()
            loss_sum += float(loss.detach()) * len(yb)
            correct += int((logits.argmax(1) == yb).sum())
            tot += len(yb)
        vp, vy = predict(model, val_loader)
        va_acc = float((vp == vy).mean())
        history.append({"epoch": ep, "train_loss": loss_sum / tot, "train_acc": correct / tot, "val_acc": va_acc})
        print(
            f"[ep {ep:02d}/{args.epochs}] loss={loss_sum / tot:.3f} train_acc={correct / tot:.3f} "
            f"val_acc={va_acc:.3f} ({time.time() - te0:.0f}s)",
            flush=True,
        )
        if va_acc > best_val:
            best_val, best_state = va_acc, to_plain(model)

    # final model = best-val weights, plain fc head
    final = models.resnet18(weights=None)
    final.fc = nn.Linear(final.fc.in_features, len(EMOTIONS))
    final.load_state_dict(best_state)

    test_plain = report(*predict(final, test_loader))
    test_tta = report(*predict(final, test_loader, tta=True))
    print(f"TEST acc={test_plain['accuracy']} macroF1={test_plain['macro_f1']} | with flip-TTA acc={test_tta['accuracy']}", flush=True)

    out = Path(args.out)
    old = load_ckpt_model(out)
    old_test = report(*predict(old, test_loader)) if old is not None else None
    if old_test:
        print(f"Previous checkpoint on same test split: acc={old_test['accuracy']} macroF1={old_test['macro_f1']}", flush=True)

    payload = {
        "model_state": best_state,
        "emotions": EMOTIONS,
        "arch": "resnet18",
        "input_size": SIZE,
        "dataset": "FER-2013 (full, stratified 80/10/10)",
        "pretrained": "ImageNet1K_V1",
        "version": 2,
        "best_val_acc": best_val,
        "test_acc": test_plain["accuracy"],
        "history": history,
    }
    exp = ROOT / "experiments" / "fer_finetune_v2"
    exp.mkdir(parents=True, exist_ok=True)
    torch.save(payload, exp / "resnet18_fer2013_v2.pt")

    promoted = old_test is None or test_plain["accuracy"] > old_test["accuracy"]
    if promoted:
        if out.is_file():
            backup = out.with_name(out.stem + "_v1.pt")
            if not backup.exists():
                shutil.copy2(out, backup)
        out.parent.mkdir(parents=True, exist_ok=True)
        torch.save(payload, out)

    metrics = {
        "dataset": "FER-2013 (public, Kaggle ICML 2013 challenge train.csv)",
        "pretrained_backbone": "torchvision ResNet18 ImageNet1K_V1",
        "split": {"train": len(tr), "val": len(va), "test": len(te), "seed": args.seed, "stratified": True},
        "hyperparams": vars(args),
        "best_val_acc": round(best_val, 4),
        "test": test_plain,
        "test_flip_tta": {k: test_tta[k] for k in ("accuracy", "macro_f1")},
        "previous_model_test": {k: old_test[k] for k in ("accuracy", "macro_f1")} if old_test else None,
        "promoted_to": str(out) if promoted else None,
        "history": history,
        "minutes": round((time.time() - t0) / 60, 1),
    }
    (exp / "metrics.json").write_text(json.dumps(metrics, indent=2), encoding="utf-8")
    print(json.dumps({k: metrics[k] for k in ("best_val_acc", "test_flip_tta", "previous_model_test", "promoted_to", "minutes")}, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
