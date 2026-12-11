#!/usr/bin/env python3
"""Learned T/P/R head for real talking-face video, evaluated leave-one-actor-out.

Inputs: experiments/real_cache/*.npz (scripts/cache_real_features.py).
Every reported number is from actors the model never saw in training
(LeaveOneGroupOut over the CREMA-D actors). The chosen model is then refit on
all actors and saved to models/real_tpr_head.joblib.

Writes experiments/real_learned/{results.json, RESULTS.md}.

Usage:
  PYTHONPATH=. python scripts/train_real_tpr_classifier.py
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from src.classify.temporal_features import clip_features  # noqa: E402

CLASSES = ["Transient", "Persistent", "Recurrent", "BaselineStable"]
FEATURE_SETS = {"fer (deviation + emotion-rise)": False, "fer + landmarks": True}


def load(manifest: Path, cache: Path, use_lmk: bool):
    X, y, g, ids = [], [], [], []
    for c in json.loads(manifest.read_text())["clips"]:
        cid = f"a{c['actor']}_{Path(c['path']).stem}"
        z = np.load(cache / f"{cid}.npz")
        X.append(clip_features(z["fer"], z["valid_fer"], z["lmk"] if use_lmk else None,
                               z["valid_lmk"] if use_lmk else None, float(z["fps"]), int(z["cal_frames"])))
        y.append(c["expect"]); g.append(c["actor"]); ids.append(cid)
    return np.array(X), np.array(y), np.array(g), ids


def models():
    from sklearn.ensemble import ExtraTreesClassifier, RandomForestClassifier
    from sklearn.linear_model import LogisticRegression
    from sklearn.pipeline import make_pipeline
    from sklearn.preprocessing import StandardScaler

    return {
        "ExtraTrees": ExtraTreesClassifier(n_estimators=600, min_samples_leaf=2, class_weight="balanced", random_state=0),
        "RandomForest": RandomForestClassifier(n_estimators=600, min_samples_leaf=2, class_weight="balanced", random_state=0),
        "LogReg": make_pipeline(StandardScaler(), LogisticRegression(C=0.3, max_iter=5000)),
    }


def main() -> int:
    import joblib
    from sklearn.metrics import accuracy_score, confusion_matrix, f1_score
    from sklearn.model_selection import LeaveOneGroupOut, cross_val_predict

    ap = argparse.ArgumentParser()
    ap.add_argument("--manifest", default=str(ROOT / "data/raw/cremad_tpr/manifest.json"))
    ap.add_argument("--cache", default=str(ROOT / "experiments/real_cache"))
    ap.add_argument("--out", default=str(ROOT / "experiments/real_learned"))
    ap.add_argument("--model-out", default=str(ROOT / "models/real_tpr_head.joblib"))
    args = ap.parse_args()

    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    report: dict = {"protocol": "leave-one-actor-out; every number is on unseen actors", "runs": {}}
    data = {fs: load(Path(args.manifest), Path(args.cache), lm) for fs, lm in FEATURE_SETS.items()}
    for fs, (X, y, g, ids) in data.items():
        for name, m in models().items():
            p = cross_val_predict(m, X, y, groups=g, cv=LeaveOneGroupOut())
            key = f"{name} | {fs}"
            report["runs"][key] = {
                "accuracy": round(float(accuracy_score(y, p)), 4),
                "macro_f1": round(float(f1_score(y, p, average="macro")), 4),
                "confusion_matrix": confusion_matrix(y, p, labels=CLASSES).tolist(),
                "per_actor_accuracy": {a: round(float(np.mean(p[g == a] == y[g == a])), 3) for a in sorted(set(g))},
                "n_features": int(X.shape[1]),
                "errors": [{"clip": i, "true": t, "pred": q} for i, t, q in zip(ids, y, p) if t != q],
            }
            r = report["runs"][key]
            print(f"{key:45s} acc={r['accuracy']:.3f} macroF1={r['macro_f1']:.3f}", flush=True)

    best = max(report["runs"], key=lambda k: report["runs"][k]["macro_f1"])
    report["best"] = best
    name, fs = [s.strip() for s in best.split("|")]
    X, y, _, _ = data[fs]
    joblib.dump({"model": models()[name].fit(X, y), "features": fs, "use_landmarks": FEATURE_SETS[fs],
                 "classes": CLASSES, "note": "refit on all actors; held-out scores in experiments/real_learned"},
                args.model_out)
    (out / "results.json").write_text(json.dumps(report, indent=2))

    b = report["runs"][best]
    md = ["# Learned T/P/R head on real faces (CREMA-D, leave-one-actor-out)", "",
          "Every number is measured on an actor the model never saw in training.", "",
          "| Model | Features | Accuracy | Macro-F1 |", "|---|---|---:|---:|"]
    for k, r in report["runs"].items():
        m, f = [s.strip() for s in k.split("|")]
        md.append(f"| {m} | {f} | {r['accuracy']:.3f} | {r['macro_f1']:.3f} |")
    md += ["", f"## Best: {best}", "", "| | " + " | ".join(CLASSES) + " |", "|---" * (len(CLASSES) + 1) + "|"]
    for cname, row in zip(CLASSES, b["confusion_matrix"]):
        md.append(f"| **{cname}** | " + " | ".join(str(v) for v in row) + " |")
    md += ["", "Per-actor accuracy: " + ", ".join(f"{a}: {v:.2f}" for a, v in b["per_actor_accuracy"].items()), "",
           "Caveats: 120 clips / 12 actors; acted CREMA-D takes concatenated per actor with a fixed recipe "
           "(controlled benchmark, not spontaneous emotion). The best row was picked on these same folds, "
           "so it is slightly optimistic."]
    (out / "RESULTS.md").write_text("\n".join(md) + "\n")
    print("\n".join(md))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
