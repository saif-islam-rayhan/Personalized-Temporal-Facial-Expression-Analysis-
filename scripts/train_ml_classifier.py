#!/usr/bin/env python3
"""Train RandomForest clip classifier and compare against rules (Phase 7)."""

from __future__ import annotations

import json
from pathlib import Path

import numpy as np
import yaml
from sklearn.metrics import accuracy_score, classification_report, confusion_matrix, f1_score
from sklearn.model_selection import train_test_split

from src.baseline import fit_baseline
from src.classify.features import FEATURE_NAMES, segments_to_vector
from src.classify.ml import feature_importance, save_importance, train_random_forest
from src.classify.rules import classify_tpr as classify_rules
from src.deviation import compute_deviation
from src.segment import build_segments


def featurize(X, valid, fps, cfg):
    baseline = fit_baseline(X, valid, fps, cfg)
    deviation = compute_deviation(X, valid, baseline, cfg, fps)
    segments = build_segments(deviation, fps, cfg)
    end_elevated = bool(deviation.elevated[-1]) if len(deviation.elevated) else False
    vec = segments_to_vector(segments, end_elevated)
    rule = classify_rules(segments, end_elevated, cfg)
    return vec, rule, segments, end_elevated


def main() -> int:
    root = Path("data/processed/synthetic_clips")
    index_path = root / "index.json"
    if not index_path.is_file():
        raise SystemExit("Run scripts/generate_synthetic_clips.py first")

    with open("configs/default.yaml") as f:
        cfg = yaml.safe_load(f)
    index = json.loads(index_path.read_text())

    Xs, ys, rules = [], [], []
    for row in index:
        data = np.load(row["path"], allow_pickle=True)
        X = data["X"]
        valid = data["valid"].astype(bool)
        fps = float(data["fps"])
        label = str(data["label"])
        vec, rule, _, _ = featurize(X, valid, fps, cfg)
        Xs.append(vec)
        ys.append(label)
        rules.append(rule)

    X_all = np.vstack(Xs)
    y_all = np.array(ys, dtype=object)
    rules = np.array(rules, dtype=object)

    X_tr, X_te, y_tr, y_te, r_tr, r_te = train_test_split(
        X_all, y_all, rules, test_size=0.3, random_state=42, stratify=y_all
    )
    clf = train_random_forest(X_tr, y_tr)
    model_path = Path("models/clip_rf.joblib")
    clf.save(model_path)

    pred = np.array([clf.model.predict(X_te[i : i + 1])[0] for i in range(len(X_te))], dtype=object)
    # normalize predictions to strings
    pred = pred.astype(object)

    out = Path("experiments/ml")
    out.mkdir(parents=True, exist_ok=True)

    report = {
        "n_train": int(len(y_tr)),
        "n_test": int(len(y_te)),
        "feature_names": FEATURE_NAMES,
        "rules": {
            "accuracy": float(accuracy_score(y_te, r_te)),
            "macro_f1": float(f1_score(y_te, r_te, average="macro")),
        },
        "ml": {
            "accuracy": float(accuracy_score(y_te, pred)),
            "macro_f1": float(f1_score(y_te, pred, average="macro")),
            "classification_report": classification_report(y_te, pred, output_dict=True),
            "confusion_matrix": confusion_matrix(
                y_te, pred, labels=["BaselineStable", "Transient", "Persistent", "Recurrent"]
            ).tolist(),
            "labels": ["BaselineStable", "Transient", "Persistent", "Recurrent"],
        },
        "model_path": str(model_path),
    }
    (out / "rules_vs_ml.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
    imp = feature_importance(clf)
    save_importance(out / "feature_importance.json", imp)

    print("Rules  acc={:.3f} macroF1={:.3f}".format(report["rules"]["accuracy"], report["rules"]["macro_f1"]))
    print("ML     acc={:.3f} macroF1={:.3f}".format(report["ml"]["accuracy"], report["ml"]["macro_f1"]))
    print(f"Saved model → {model_path}")
    print(f"Saved report → {out / 'rules_vs_ml.json'}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
