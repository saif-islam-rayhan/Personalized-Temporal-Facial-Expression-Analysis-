#!/usr/bin/env python3
"""Phase 8 evaluation: synthetic set + personalization ablation summary."""

from __future__ import annotations

import csv
import json
from pathlib import Path

import numpy as np
import yaml

from src.eval import clip_classification_metrics
from src.pipeline import run_from_features


def eval_synthetic(cfg) -> dict:
    root = Path("data/processed/synthetic_clips")
    index = json.loads((root / "index.json").read_text())
    y_true, y_pred = [], []
    for row in index:
        data = np.load(row["path"], allow_pickle=True)
        r = run_from_features(
            data["X"],
            data["valid"].astype(bool),
            float(data["fps"]),
            cfg,
            clip_id=Path(row["path"]).stem,
        )
        y_true.append(str(data["label"]))
        y_pred.append(r.clip_class)
    metrics = clip_classification_metrics(y_true, y_pred)
    return {"n": len(y_true), "metrics": metrics, "y_true": y_true, "y_pred": y_pred}


def load_ablation_csv(path: Path) -> dict:
    if not path.is_file():
        return {"available": False}
    rows = list(csv.DictReader(path.open()))
    by_mode = {}
    for r in rows:
        by_mode.setdefault(r["mode"], []).append(r)
    summary = {}
    for mode, items in by_mode.items():
        y_true = [x["expect"] for x in items]
        y_pred = [x["pred"] for x in items]
        summary[mode] = clip_classification_metrics(
            y_true, y_pred, labels=["Transient", "Persistent", "Recurrent"]
        )
    return {"available": True, "by_mode": summary, "n_rows": len(rows)}


def main() -> int:
    with open("configs/default.yaml") as f:
        cfg = yaml.safe_load(f)

    out = Path("experiments/eval")
    out.mkdir(parents=True, exist_ok=True)

    syn = eval_synthetic(cfg)
    abl = load_ablation_csv(Path("experiments/ablations/personal_vs_global/summary.csv"))

    # optional ML metrics if trained
    ml_path = Path("experiments/ml/rules_vs_ml.json")
    ml = json.loads(ml_path.read_text()) if ml_path.is_file() else None

    fer_path = Path("experiments/runs/fer_embedding_e2e/summary.json")
    fer = json.loads(fer_path.read_text()) if fer_path.is_file() else None
    ft_path = Path("experiments/fer_finetune/metrics.json")
    ft = json.loads(ft_path.read_text()) if ft_path.is_file() else None

    payload = {
        "fer_finetune": ft,
        "fer_tpr_e2e": fer,
        "synthetic_rules": {
            "n": syn["n"],
            "accuracy": syn["metrics"]["accuracy"],
            "macro_f1": syn["metrics"]["macro_f1"],
            "confusion_matrix": syn["metrics"]["confusion_matrix"],
            "labels": syn["metrics"]["labels"],
            "per_class": syn["metrics"]["per_class"],
        },
        "personalization_ablation": abl,
        "rules_vs_ml": ml,
    }
    (out / "results.json").write_text(json.dumps(payload, indent=2), encoding="utf-8")

    # Markdown table for thesis
    lines = [
        "# PTFEA Evaluation Results",
        "",
        "## FER fine-tune + baseline-relative T/P/R",
        "",
        "- Backbone: ImageNet ResNet18 → fine-tuned on public **FER-2013**",
        "- Checkpoint: `models/fer/resnet18_fer2013.pt`",
        "- Fine-tune metrics: `experiments/fer_finetune/metrics.json`",
        "- PTFEA FER E2E summary: `experiments/runs/fer_embedding_e2e/summary.json`",
        "",
    ]
    if ft:
        lines += [
            f"- Fine-tune best val acc: {ft.get('best_val_acc', ft.get('final_val_acc'))}",
            "",
        ]
    if fer:
        video_acc = None
        vres = fer.get("video_results") or {}
        if vres:
            video_acc = sum(1 for r in vres.values() if r.get("ok")) / max(len(vres), 1)
        lines += [
            "| Path | Accuracy |",
            "|---|---:|",
            f"| FER prototype logits → T/P/R | **{fer.get('proto_accuracy', 0):.3f}** |",
        ]
        if video_acc is not None:
            lines.append(f"| FER Neutral/Happy videos → T/P/R | **{video_acc:.3f}** |")
        lines += [
            "",
            "This is the core research claim check: personal baseline + deviation duration/return classifies Transient / Persistent / Recurrent.",
            "",
        ]
    lines += [
        "## Synthetic clip classification (rules)",
        "",
        f"- N = {syn['n']}",
        f"- Accuracy = {syn['metrics']['accuracy']:.3f}",
        f"- Macro-F1 = {syn['metrics']['macro_f1']:.3f}",
        "",
        "| Class | Precision | Recall | F1 | Support |",
        "|---|---:|---:|---:|---:|",
    ]
    for lab, d in syn["metrics"]["per_class"].items():
        lines.append(
            f"| {lab} | {d['precision']:.3f} | {d['recall']:.3f} | {d['f1']:.3f} | {d['support']} |"
        )

    if abl.get("available"):
        lines += ["", "## Personalization ablation (smoke T/P/R)", ""]
        lines += ["| Mode | Accuracy | Macro-F1 |", "|---|---:|---:|"]
        for mode, m in abl["by_mode"].items():
            lines.append(f"| {mode} | {m['accuracy']:.3f} | {m['macro_f1']:.3f} |")

    if ml:
        lines += [
            "",
            "## Rules vs ML (held-out synthetic)",
            "",
            f"| Backend | Accuracy | Macro-F1 |",
            f"|---|---:|---:|",
            f"| Rules | {ml['rules']['accuracy']:.3f} | {ml['rules']['macro_f1']:.3f} |",
            f"| ML (RF) | {ml['ml']['accuracy']:.3f} | {ml['ml']['macro_f1']:.3f} |",
        ]

    md = "\n".join(lines) + "\n"
    (out / "RESULTS.md").write_text(md, encoding="utf-8")
    # also copy into reports
    Path("reports/phase8").mkdir(parents=True, exist_ok=True)
    Path("reports/phase8/RESULTS.md").write_text(md, encoding="utf-8")

    print(md)
    print(f"Wrote experiments/eval/results.json and reports/phase8/RESULTS.md")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
