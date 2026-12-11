#!/usr/bin/env python3
"""Evaluate PTFEA on real-face T/P/R clips (manifest from build_cremad_tpr.py).

Reports, per feature backend:
  * T/P/R/Stable accuracy, macro-F1, confusion matrix
  * emotion-label accuracy: did the elevated segment get the right emotion?
Writes experiments/real_eval/{results.json, RESULTS.md}.

Usage:
  PYTHONPATH=. python scripts/eval_real_videos.py --backends fer,landmarks
"""

from __future__ import annotations

import argparse
import json
import sys
import time
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from src.io_utils import deep_update, load_config, load_config_with_overlay  # noqa: E402
from src.pipeline import run_pipeline  # noqa: E402
from src.resources import recycled_map, safe_workers  # noqa: E402

CLASSES = ["Transient", "Persistent", "Recurrent", "BaselineStable"]
FER_NAME = {"happy": "Happy", "sad": "Sad", "angry": "Angry", "fearful": "Fear", "disgust": "Disgust", "surprised": "Surprise"}


def config_for(backend: str, calib: float, overlay: str | None = None) -> dict:
    """backend = 'fer' | 'landmarks', optionally ':global_clip' for the non-personal ablation.
    overlay = optional extra YAML (e.g. configs/real_video.yaml) applied after the backend config."""
    feat, _, mode = backend.partition(":")
    base = ROOT / "configs/default.yaml"
    cfg = load_config_with_overlay(base, ROOT / "configs/fer_embedding.yaml") if feat == "fer" else load_config(base)
    if overlay:
        cfg = deep_update(cfg, load_config(overlay))
    return deep_update(cfg, {"baseline": {"mode": mode or "personal", "calibration_seconds": calib},
                             "output": {"save_timeline_plot": True}})


def scores(y_true: list[str], y_pred: list[str]) -> dict:
    cm = np.zeros((len(CLASSES), len(CLASSES)), dtype=int)
    for t, p in zip(y_true, y_pred):
        cm[CLASSES.index(t), CLASSES.index(p) if p in CLASSES else 0] += 1
    f1s = []
    per = {}
    for i, c in enumerate(CLASSES):
        if cm[i].sum() == 0:
            continue
        prec = cm[i, i] / max(cm[:, i].sum(), 1)
        rec = cm[i, i] / cm[i].sum()
        f1 = 2 * prec * rec / max(prec + rec, 1e-9)
        f1s.append(f1)
        per[c] = {"precision": round(prec, 3), "recall": round(rec, 3), "f1": round(f1, 3), "n": int(cm[i].sum())}
    return {
        "n": len(y_true),
        "accuracy": round(float(np.mean([t == p for t, p in zip(y_true, y_pred)])), 4),
        "macro_f1": round(float(np.mean(f1s)), 4),
        "per_class": per,
        "confusion_matrix": cm.tolist(),
        "labels": CLASSES,
    }


def run_one(job: tuple[str, dict, str, str | None]) -> dict:
    backend, c, outdir, overlay = job
    import torch

    torch.set_num_threads(2)
    cfg = config_for(backend, float(c["calibration_seconds"]), overlay)
    clip_id = f"a{c['actor']}_{Path(c['path']).stem}"
    try:
        r = run_pipeline(str(ROOT / c["path"]), cfg, output_dir=outdir, clip_id=clip_id).to_json_dict()
        pred, emo = r["class"], r.get("emotion") or {}
        seg_emos = [s.get("emotion") for s in r["segments"] if s.get("emotion")]
        err = None
    except Exception as e:  # keep evaluating the rest
        pred, emo, seg_emos, err = "ERROR", {}, [], str(e)
    want = FER_NAME.get(c["emotion"] or "", None)
    print(f"[{backend}] {c['path']:52s} expect={c['expect']:14s} pred={pred:14s} {emo.get('sequence_text') or err or ''}", flush=True)
    return {
        "clip": c["path"], "actor": c["actor"], "emotion": c["emotion"], "expect": c["expect"], "pred": pred,
        "correct": pred == c["expect"],
        "sequence": emo.get("sequence_text"),
        "baseline_emotion": emo.get("baseline_emotion"),
        "segment_emotions": seg_emos,
        # emotion correct = most frequent segment emotion equals the acted emotion
        "emotion_correct": (max(set(seg_emos), key=seg_emos.count) == want) if (want and seg_emos) else None,
        "error": err,
    }


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--manifest", default=str(ROOT / "data/raw/cremad_tpr/manifest.json"))
    ap.add_argument("--backends", default="fer,landmarks,fer:global_clip")
    ap.add_argument("--out", default=str(ROOT / "experiments/real_eval"))
    ap.add_argument("--workers", type=int, default=0, help="0 = auto from free RAM")
    ap.add_argument("--overlay", default=None, help="extra config overlay, e.g. configs/real_video.yaml")
    args = ap.parse_args()

    clips = json.loads(Path(args.manifest).read_text())["clips"]
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    report: dict = {"manifest": args.manifest, "overlay": args.overlay, "backends": {}}

    for backend in [b.strip() for b in args.backends.split(",") if b.strip()]:
        t0 = time.time()
        jobs = [(backend, c, str(out / "runs" / backend.replace(":", "_")), args.overlay) for c in clips]
        workers = safe_workers(args.workers)
        print(f"[{backend}] workers={workers}", flush=True)
        rows = list(recycled_map(run_one, jobs, workers))

        emo_rows = [r for r in rows if r["emotion_correct"] is not None]
        report["backends"][backend] = {
            "tpr": scores([r["expect"] for r in rows], [r["pred"] for r in rows]),
            "emotion_label_accuracy": round(float(np.mean([r["emotion_correct"] for r in emo_rows])), 4) if emo_rows else None,
            "emotion_label_n": len(emo_rows),
            "baseline_neutral_rate": round(float(np.mean([r["baseline_emotion"] == "Neutral" for r in rows if r["baseline_emotion"]])), 4) if any(r["baseline_emotion"] for r in rows) else None,
            "seconds": round(time.time() - t0, 1),
            "rows": rows,
        }

    (out / "results.json").write_text(json.dumps(report, indent=2))

    md = ["# Real-face evaluation (CREMA-D same-actor T/P/R clips)", "",
          f"Config overlay: {args.overlay or 'none (defaults)'}", "",
          f"Clips: {len(clips)} | actors: {len({c['actor'] for c in clips})} | emotions: {sorted({c['emotion'] for c in clips if c['emotion']})}", "",
          "| Backend | T/P/R Acc | Macro-F1 | Emotion-label Acc | Baseline = Neutral |", "|---|---:|---:|---:|---:|"]
    for b, r in report["backends"].items():
        md.append(f"| {b} | {r['tpr']['accuracy']:.3f} | {r['tpr']['macro_f1']:.3f} | "
                  f"{r['emotion_label_accuracy'] if r['emotion_label_accuracy'] is not None else '-'} | {r['baseline_neutral_rate']} |")
    for b, r in report["backends"].items():
        md += ["", f"## {b}: confusion matrix (rows = true, cols = predicted)", "",
               "| | " + " | ".join(CLASSES) + " |", "|---" * (len(CLASSES) + 1) + "|"]
        for name, row in zip(CLASSES, r["tpr"]["confusion_matrix"]):
            md.append(f"| **{name}** | " + " | ".join(str(v) for v in row) + " |")
    md += ["", "Disclosure: acted CREMA-D takes concatenated per actor (controlled benchmark, not spontaneous emotion)."]
    (out / "RESULTS.md").write_text("\n".join(md) + "\n")
    print("\n".join(md))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
