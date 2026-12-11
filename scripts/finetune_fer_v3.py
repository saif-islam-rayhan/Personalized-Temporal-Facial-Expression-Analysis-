#!/usr/bin/env python3
"""Fine-tune v3: domain-adapt the FER model to real video faces.

Starts from a pretrained checkpoint (default: v2 = ImageNet ResNet18 -> FER-2013) and keeps
training on a MIX of
  * FER-2013 (48 px web faces, 7 classes), same stratified split as v2 (seed 42), and
  * CREMA-D video frames cropped by the pipeline's own MediaPipe crop
    (scripts/extract_cremad_crops.py), labeled by the take's acted emotion.

Leakage guard: the real-face T/P/R benchmark uses actors 1001-1012. Those actors are
refused here. Actors --val-first..1091 are held out for model selection; the rest train.

The checkpoint format matches src/features/embedding.py (resnet18, gray input, input_size).
Nothing is promoted automatically: the output goes to models/fer/resnet18_fer_v3.pt and is
only worth using if the real-face T/P/R evaluation improves.

Usage:
  PYTHONPATH=. python -u scripts/finetune_fer_v3.py --epochs 8
"""

from __future__ import annotations

import argparse
import json
import sys
import time
from pathlib import Path

import cv2
import numpy as np
import torch
import torch.nn as nn
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

from finetune_fer_v2 import EMOTIONS, load_all, report, stratified_split  # noqa: E402

EVAL_ACTORS = set(range(1001, 1013))
STORE = 96  # CREMA-D crops are kept at 96 px gray in RAM (~0.5 GB for 66 actors)


def load_cremad(crop_dir: Path, actors: list[int]) -> tuple[np.ndarray, np.ndarray]:
    xs, ys = [], []
    for a in actors:
        f = crop_dir / f"a{a}.npz"
        if not f.is_file():
            continue
        d = np.load(f)
        for img in d["X"]:
            g = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
            xs.append(cv2.resize(g, (STORE, STORE), interpolation=cv2.INTER_AREA))
        ys.append(d["y"])
    if not xs:
        return np.zeros((0, STORE, STORE), np.uint8), np.zeros(0, np.int64)
    return np.stack(xs), np.concatenate(ys)


class Faces(Dataset):
    def __init__(self, X: np.ndarray, y: np.ndarray, size: int, train: bool):
        self.X, self.y = X, y
        norm = [transforms.ToTensor(), transforms.Normalize([0.5], [0.5])]
        if train:
            self.tf = transforms.Compose([
                transforms.ToPILImage(),
                transforms.RandomResizedCrop(size, scale=(0.8, 1.0), ratio=(0.9, 1.1)),
                transforms.RandomHorizontalFlip(),
                transforms.RandomRotation(12),
                transforms.ColorJitter(brightness=0.3, contrast=0.3),
                *norm,
                transforms.RandomErasing(p=0.3, scale=(0.02, 0.12)),
            ])
        else:
            self.tf = transforms.Compose([transforms.ToPILImage(), transforms.Resize((size, size)), *norm])

    def __len__(self) -> int:
        return len(self.y)

    def __getitem__(self, i: int):
        return self.tf(self.X[i]).repeat(3, 1, 1), int(self.y[i])


class Mixed(Dataset):
    """Each epoch draws n_fer FER-2013 faces + n_crema CREMA-D crops at random."""

    def __init__(self, a: Faces, b: Faces, n_a: int, n_b: int, seed: int):
        self.a, self.b, self.n_a, self.n_b = a, b, min(n_a, len(a)), min(n_b, len(b))
        self.rng = np.random.default_rng(seed)
        self.resample()

    def resample(self) -> None:
        self.ia = self.rng.choice(len(self.a), self.n_a, replace=False)
        self.ib = self.rng.choice(len(self.b), self.n_b, replace=False)

    def __len__(self) -> int:
        return self.n_a + self.n_b

    def __getitem__(self, i: int):
        return self.a[int(self.ia[i])] if i < self.n_a else self.b[int(self.ib[i - self.n_a])]


@torch.no_grad()
def predict(model: nn.Module, loader: DataLoader, tta: bool = True) -> tuple[np.ndarray, np.ndarray]:
    model.eval()
    ps, ys = [], []
    for x, y in loader:
        p = model(x).softmax(1)
        if tta:
            p = p + model(torch.flip(x, dims=[3])).softmax(1)
        ps.append(p.argmax(1).numpy())
        ys.append(y.numpy())
    return np.concatenate(ps), np.concatenate(ys)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--init", default=str(ROOT / "models/fer/resnet18_fer2013.pt"), help="pretrained checkpoint")
    ap.add_argument("--zip", default=str(ROOT / "data/raw/fer2013/train.csv.zip"))
    ap.add_argument("--crops", default=str(ROOT / "data/processed/cremad_crops"))
    ap.add_argument("--first", type=int, default=1013)
    ap.add_argument("--val-first", type=int, default=1080)
    ap.add_argument("--last", type=int, default=1091)
    ap.add_argument("--size", type=int, default=80)
    ap.add_argument("--epochs", type=int, default=8)
    ap.add_argument("--per-epoch", type=int, default=12000, help="faces per source per epoch")
    ap.add_argument("--batch-size", type=int, default=128)
    ap.add_argument("--lr", type=float, default=6e-4)
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--threads", type=int, default=12)
    ap.add_argument("--workers", type=int, default=4)
    ap.add_argument("--out", default=str(ROOT / "models/fer/resnet18_fer_v3.pt"))
    args = ap.parse_args()

    train_actors = [a for a in range(args.first, args.val_first)]
    val_actors = [a for a in range(args.val_first, args.last + 1)]
    if EVAL_ACTORS & set(train_actors + val_actors):
        raise SystemExit("refusing: actors 1001-1012 are the real-face evaluation set")

    torch.manual_seed(args.seed)
    torch.set_num_threads(args.threads)
    t0 = time.time()

    Xf, yf = load_all(Path(args.zip))
    tr, va, te = stratified_split(yf, args.seed)  # identical split to v2
    Xc, yc = load_cremad(Path(args.crops), train_actors)
    Xv, yv = load_cremad(Path(args.crops), val_actors)
    print(f"FER train={len(tr)} val={len(va)} test={len(te)} | CREMA-D train={len(yc)} "
          f"({len(train_actors)} actors) val={len(yv)} ({len(val_actors)} actors) | {time.time() - t0:.0f}s", flush=True)
    if len(yc) == 0:
        raise SystemExit("no CREMA-D crops found; run scripts/extract_cremad_crops.py first")

    S = args.size
    mixed = Mixed(Faces(Xf[tr], yf[tr], S, True), Faces(Xc, yc, S, True), args.per_epoch, args.per_epoch, args.seed)
    ev = lambda X, y: DataLoader(Faces(X, y, S, False), batch_size=256, num_workers=2)  # noqa: E731
    fer_val, fer_test, cre_val = ev(Xf[va], yf[va]), ev(Xf[te], yf[te]), ev(Xv, yv)

    payload = torch.load(args.init, map_location="cpu", weights_only=False)
    model = models.resnet18(weights=None)
    model.fc = nn.Linear(model.fc.in_features, len(EMOTIONS))
    model.load_state_dict(payload["model_state"])
    head = model.fc
    model.fc = nn.Sequential(nn.Dropout(0.3), head)

    def plain() -> nn.Module:
        m = models.resnet18(weights=None)
        m.fc = nn.Linear(m.fc.in_features, len(EMOTIONS))
        sd = {k: v.detach().clone() for k, v in model.state_dict().items()}
        sd["fc.weight"], sd["fc.bias"] = sd.pop("fc.1.weight"), sd.pop("fc.1.bias")
        m.load_state_dict(sd)
        return m

    # before fine-tuning: what the pretrained model already does on both domains, at its own input size
    S0 = int(payload.get("input_size", 64))
    ev0 = lambda X, y: DataLoader(Faces(X, y, S0, False), batch_size=256, num_workers=2)  # noqa: E731
    base_fer = report(*predict(plain(), ev0(Xf[te], yf[te])))
    base_cre = report(*predict(plain(), ev0(Xv, yv)))
    print(f"pretrained ({S0}px): FER test acc={base_fer['accuracy']} | CREMA-D val acc={base_cre['accuracy']}", flush=True)

    counts = np.bincount(np.concatenate([yf[tr], yc]), minlength=7).astype(float)
    w = torch.tensor((counts.sum() / (7 * np.maximum(counts, 1))) ** 0.5, dtype=torch.float32)
    criterion = nn.CrossEntropyLoss(weight=w, label_smoothing=0.1)
    opt = torch.optim.AdamW(model.parameters(), lr=args.lr, weight_decay=5e-4)
    steps = (len(mixed) + args.batch_size - 1) // args.batch_size
    sched = torch.optim.lr_scheduler.OneCycleLR(opt, max_lr=args.lr, epochs=args.epochs, steps_per_epoch=steps,
                                                pct_start=0.15)

    history, best, best_sd = [], -1.0, None
    for ep in range(1, args.epochs + 1):
        e0 = time.time()
        mixed.resample()
        loader = DataLoader(mixed, batch_size=args.batch_size, shuffle=True, num_workers=args.workers, drop_last=True)
        model.train()
        tot, correct, loss_sum = 0, 0, 0.0
        for xb, yb in loader:
            opt.zero_grad(set_to_none=True)
            logits = model(xb)
            loss = criterion(logits, yb)
            loss.backward()
            opt.step()
            sched.step()
            loss_sum += float(loss.detach()) * len(yb)
            correct += int((logits.argmax(1) == yb).sum())
            tot += len(yb)
        m = plain()
        fv = float(np.mean(np.equal(*predict(m, fer_val))))
        cv = float(np.mean(np.equal(*predict(m, cre_val))))
        score = (fv + cv) / 2  # keep FER-2013 skill while learning the video domain
        history.append({"epoch": ep, "train_loss": loss_sum / tot, "train_acc": correct / tot,
                        "fer_val_acc": fv, "cremad_val_acc": cv})
        print(f"[ep {ep:02d}/{args.epochs}] loss={loss_sum / tot:.3f} train_acc={correct / tot:.3f} "
              f"fer_val={fv:.3f} cremad_val={cv:.3f} ({time.time() - e0:.0f}s)", flush=True)
        if score > best:
            best, best_sd = score, m.state_dict()

    final = models.resnet18(weights=None)
    final.fc = nn.Linear(final.fc.in_features, len(EMOTIONS))
    final.load_state_dict(best_sd)
    fer_t = report(*predict(final, fer_test))
    cre_v = report(*predict(final, cre_val))
    print(f"FINAL: FER test acc={fer_t['accuracy']} (was {base_fer['accuracy']}) | "
          f"CREMA-D val acc={cre_v['accuracy']} (was {base_cre['accuracy']})", flush=True)

    out = Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    torch.save({
        "model_state": best_sd, "emotions": EMOTIONS, "arch": "resnet18", "input_size": S,
        "dataset": "FER-2013 + CREMA-D video crops (actors %d-%d)" % (args.first, args.last),
        "pretrained": args.init, "version": 3, "history": history,
    }, out)

    exp = ROOT / "experiments/fer_finetune_v3"
    exp.mkdir(parents=True, exist_ok=True)
    metrics = {
        "init": args.init,
        "actors": {"train": [train_actors[0], train_actors[-1]], "val": [val_actors[0], val_actors[-1]],
                   "excluded_eval": [1001, 1012]},
        "n": {"fer_train": int(len(tr)), "cremad_train": int(len(yc)), "cremad_val": int(len(yv))},
        "hyperparams": vars(args),
        "pretrained_fer_test": {k: base_fer[k] for k in ("accuracy", "macro_f1")},
        "pretrained_cremad_val": {k: base_cre[k] for k in ("accuracy", "macro_f1")},
        "fer_test": fer_t,
        "cremad_val": cre_v,
        "history": history,
        "checkpoint": str(out),
        "minutes": round((time.time() - t0) / 60, 1),
    }
    (exp / "metrics.json").write_text(json.dumps(metrics, indent=2), encoding="utf-8")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
