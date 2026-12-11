#!/usr/bin/env python3
"""Fine-tune ImageNet-pretrained ResNet18 on public FER-2013.

Saves:
  models/fer/resnet18_fer2013.pt
  experiments/fer_finetune/metrics.json
"""

from __future__ import annotations

import argparse
import csv
import json
import random
import zipfile
from collections import Counter
from pathlib import Path

import numpy as np
import torch
import torch.nn as nn
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms

EMOTIONS = ["Angry", "Disgust", "Fear", "Happy", "Sad", "Surprise", "Neutral"]
ROOT = Path(__file__).resolve().parents[1]


class FER2013CSV(Dataset):
    def __init__(self, rows: list[tuple[int, np.ndarray]], train: bool):
        self.rows = rows
        if train:
            self.tf = transforms.Compose(
                [
                    transforms.ToPILImage(),
                    transforms.Resize((64, 64)),
                    transforms.RandomHorizontalFlip(),
                    transforms.RandomRotation(10),
                    transforms.RandomAffine(degrees=0, translate=(0.05, 0.05)),
                    transforms.ToTensor(),
                    transforms.Normalize([0.5], [0.5]),
                    transforms.Lambda(lambda x: x.repeat(3, 1, 1)),
                ]
            )
        else:
            self.tf = transforms.Compose(
                [
                    transforms.ToPILImage(),
                    transforms.Resize((64, 64)),
                    transforms.ToTensor(),
                    transforms.Normalize([0.5], [0.5]),
                    transforms.Lambda(lambda x: x.repeat(3, 1, 1)),
                ]
            )

    def __len__(self) -> int:
        return len(self.rows)

    def __getitem__(self, idx: int):
        y, img = self.rows[idx]
        x = self.tf(img)
        return x, y


def load_rows_from_zip(zip_path: Path, max_rows: int | None = None) -> list[tuple[int, np.ndarray]]:
    rows: list[tuple[int, np.ndarray]] = []
    with zipfile.ZipFile(zip_path) as zf:
        name = [n for n in zf.namelist() if n.endswith(".csv")][0]
        with zf.open(name) as fh:
            import io
            import sys

            text = io.TextIOWrapper(fh, encoding="utf-8")
            reader = csv.DictReader(text)
            for row in reader:
                emotion = int(row["emotion"])
                pixels = np.fromstring(row["pixels"], sep=" ", dtype=np.uint8)
                if pixels.size != 48 * 48:
                    continue
                rows.append((emotion, pixels.reshape(48, 48)))
                if len(rows) % 2000 == 0:
                    print(f"  loaded {len(rows)} rows...", flush=True)
                if max_rows is not None and len(rows) >= max_rows:
                    break
            sys.stdout.flush()
    return rows


def build_model(num_classes: int = 7) -> nn.Module:
    weights = models.ResNet18_Weights.IMAGENET1K_V1
    model = models.resnet18(weights=weights)
    model.fc = nn.Linear(model.fc.in_features, num_classes)
    return model


def accuracy(logits: torch.Tensor, y: torch.Tensor) -> float:
    pred = logits.argmax(dim=1)
    return float((pred == y).float().mean().item())


def run_epoch(model, loader, opt, criterion, device, train: bool, scheduler=None):
    model.train(train)
    total_loss, total_acc, n = 0.0, 0.0, 0
    for x, y in loader:
        x, y = x.to(device), y.to(device)
        if train:
            opt.zero_grad(set_to_none=True)
        logits = model(x)
        loss = criterion(logits, y)
        if train:
            loss.backward()
            opt.step()
            if scheduler is not None:
                scheduler.step()
        bs = x.size(0)
        total_loss += float(loss.item()) * bs
        total_acc += accuracy(logits.detach(), y) * bs
        n += bs
    return total_loss / max(n, 1), total_acc / max(n, 1)


def class_weights(labels: list[int], num_classes: int = 7) -> torch.Tensor:
    counts = Counter(labels)
    total = sum(counts.values())
    w = []
    for i in range(num_classes):
        c = max(counts.get(i, 1), 1)
        w.append(total / (num_classes * c))
    return torch.tensor(w, dtype=torch.float32)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--zip", default=str(ROOT / "data/raw/fer2013/train.csv.zip"))
    ap.add_argument(
        "--max-rows",
        type=int,
        default=20000,
        help="Subset size (None/0 = full CSV). Default 20k for practical CPU fine-tune.",
    )
    ap.add_argument("--epochs", type=int, default=8)
    ap.add_argument("--batch-size", type=int, default=64)
    ap.add_argument("--lr", type=float, default=1e-3)
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--out", default=str(ROOT / "models/fer/resnet18_fer2013.pt"))
    args = ap.parse_args()

    random.seed(args.seed)
    np.random.seed(args.seed)
    torch.manual_seed(args.seed)

    zip_path = Path(args.zip)
    if not zip_path.is_file():
        raise SystemExit(f"Missing FER-2013 zip: {zip_path}")

    max_rows = None if args.max_rows in (None, 0, -1) else args.max_rows
    print(f"Loading FER-2013 from {zip_path} (max_rows={max_rows})...")
    rows = load_rows_from_zip(zip_path, max_rows=max_rows)
    print(f"Loaded {len(rows)} samples")

    idx = list(range(len(rows)))
    random.shuffle(idx)
    split = int(0.85 * len(idx))
    train_idx, val_idx = idx[:split], idx[split:]

    train_rows = [rows[i] for i in train_idx]
    val_rows = [rows[i] for i in val_idx]
    train_ds = FER2013CSV(train_rows, train=True)
    val_ds = FER2013CSV(val_rows, train=False)
    train_loader = DataLoader(train_ds, batch_size=args.batch_size, shuffle=True, num_workers=0)
    val_loader = DataLoader(val_ds, batch_size=args.batch_size, shuffle=False, num_workers=0)

    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    model = build_model().to(device)
    weights = class_weights([y for y, _ in train_rows]).to(device)
    criterion = nn.CrossEntropyLoss(weight=weights)

    history = []
    best_val = -1.0
    best_state = None

    # Stage 1: freeze backbone, train head
    for p in model.parameters():
        p.requires_grad = False
    for p in model.fc.parameters():
        p.requires_grad = True

    stage1_epochs = max(2, args.epochs // 3)
    opt = torch.optim.Adam(model.fc.parameters(), lr=args.lr, weight_decay=1e-4)
    print(f"Device={device} | stage1 head-only ({stage1_epochs} epochs)")
    for epoch in range(1, stage1_epochs + 1):
        tr_loss, tr_acc = run_epoch(model, train_loader, opt, criterion, device, True)
        va_loss, va_acc = run_epoch(model, val_loader, opt, criterion, device, False)
        history.append(
            {
                "stage": 1,
                "epoch": epoch,
                "train_acc": tr_acc,
                "val_acc": va_acc,
                "train_loss": tr_loss,
                "val_loss": va_loss,
            }
        )
        print(f"[stage1 {epoch}] train_acc={tr_acc:.3f} val_acc={va_acc:.3f}")
        if va_acc > best_val:
            best_val = va_acc
            best_state = {k: v.detach().cpu().clone() for k, v in model.state_dict().items()}

    # Stage 2: unfreeze layer3 + layer4 + fc
    for name, p in model.named_parameters():
        if name.startswith("layer3") or name.startswith("layer4") or name.startswith("fc"):
            p.requires_grad = True
    stage2_epochs = max(1, args.epochs - stage1_epochs)
    opt = torch.optim.Adam(
        filter(lambda p: p.requires_grad, model.parameters()),
        lr=args.lr * 0.15,
        weight_decay=1e-4,
    )
    scheduler = torch.optim.lr_scheduler.CosineAnnealingLR(opt, T_max=max(stage2_epochs, 1))

    print(f"stage2 fine-tune layer3+layer4+fc ({stage2_epochs} epochs)")
    for epoch in range(1, stage2_epochs + 1):
        tr_loss, tr_acc = run_epoch(model, train_loader, opt, criterion, device, True)
        va_loss, va_acc = run_epoch(model, val_loader, opt, criterion, device, False)
        scheduler.step()
        history.append(
            {
                "stage": 2,
                "epoch": epoch,
                "train_acc": tr_acc,
                "val_acc": va_acc,
                "train_loss": tr_loss,
                "val_loss": va_loss,
            }
        )
        print(f"[stage2 {epoch}] train_acc={tr_acc:.3f} val_acc={va_acc:.3f}")
        if va_acc > best_val:
            best_val = va_acc
            best_state = {k: v.detach().cpu().clone() for k, v in model.state_dict().items()}

    if best_state is not None:
        model.load_state_dict(best_state)

    out = Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    torch.save(
        {
            "model_state": model.state_dict(),
            "emotions": EMOTIONS,
            "arch": "resnet18",
            "input_size": 64,
            "dataset": "FER-2013",
            "pretrained": "ImageNet1K_V1",
            "max_rows": max_rows,
            "best_val_acc": best_val,
            "history": history,
        },
        out,
    )

    metrics = {
        "dataset": "FER-2013 (public)",
        "pretrained_backbone": "torchvision ResNet18 ImageNet1K_V1",
        "fine_tuned_on": str(zip_path),
        "n_loaded": len(rows),
        "n_train": len(train_idx),
        "n_val": len(val_idx),
        "final_val_acc": history[-1]["val_acc"] if history else None,
        "best_val_acc": best_val,
        "final_train_acc": history[-1]["train_acc"] if history else None,
        "checkpoint": str(out),
        "history": history,
        "emotions": EMOTIONS,
    }
    exp = ROOT / "experiments" / "fer_finetune"
    exp.mkdir(parents=True, exist_ok=True)
    (exp / "metrics.json").write_text(json.dumps(metrics, indent=2), encoding="utf-8")
    print(
        json.dumps(
            {
                k: metrics[k]
                for k in ["best_val_acc", "final_val_acc", "final_train_acc", "checkpoint", "n_train", "n_val"]
            },
            indent=2,
        )
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
