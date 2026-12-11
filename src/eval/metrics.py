"""Evaluation metrics for PTFEA clip classification (Phase 8)."""

from __future__ import annotations

from typing import Any

import numpy as np
from sklearn.metrics import (
    accuracy_score,
    classification_report,
    confusion_matrix,
    f1_score,
    precision_recall_fscore_support,
)

DEFAULT_LABELS = ["BaselineStable", "Transient", "Persistent", "Recurrent"]


def clip_classification_metrics(
    y_true: list[str] | np.ndarray,
    y_pred: list[str] | np.ndarray,
    labels: list[str] | None = None,
) -> dict[str, Any]:
    labels = labels or DEFAULT_LABELS
    y_true = np.asarray(y_true)
    y_pred = np.asarray(y_pred)
    present = [l for l in labels if l in set(y_true.tolist()) or l in set(y_pred.tolist())]
    p, r, f, s = precision_recall_fscore_support(
        y_true, y_pred, labels=present, zero_division=0
    )
    return {
        "accuracy": float(accuracy_score(y_true, y_pred)),
        "macro_f1": float(f1_score(y_true, y_pred, average="macro", zero_division=0)),
        "weighted_f1": float(f1_score(y_true, y_pred, average="weighted", zero_division=0)),
        "per_class": {
            lab: {
                "precision": float(p[i]),
                "recall": float(r[i]),
                "f1": float(f[i]),
                "support": int(s[i]),
            }
            for i, lab in enumerate(present)
        },
        "confusion_matrix": confusion_matrix(y_true, y_pred, labels=present).tolist(),
        "labels": present,
        "classification_report": classification_report(
            y_true, y_pred, labels=present, zero_division=0, output_dict=True
        ),
    }


def duration_mae(
    true_durs: list[float],
    pred_durs: list[float],
) -> float:
    if not true_durs:
        return 0.0
    a = np.asarray(true_durs, dtype=float)
    b = np.asarray(pred_durs, dtype=float)
    n = min(len(a), len(b))
    if n == 0:
        return 0.0
    return float(np.mean(np.abs(a[:n] - b[:n])))
