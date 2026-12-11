"""Optional sklearn clip classifier (Phase 7)."""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any

import numpy as np

from src.classify.features import FEATURE_NAMES, segments_to_vector
from src.types import Segment

LABELS = ["BaselineStable", "Transient", "Persistent", "Recurrent"]


class ClipMLClassifier:
    def __init__(self, model: Any | None = None, label_names: list[str] | None = None):
        self.model = model
        self.label_names = label_names or LABELS

    @classmethod
    def load(cls, path: str | Path) -> "ClipMLClassifier":
        import joblib

        path = Path(path)
        payload = joblib.load(path)
        return cls(model=payload["model"], label_names=payload.get("label_names", LABELS))

    def save(self, path: str | Path) -> None:
        import joblib

        path = Path(path)
        path.parent.mkdir(parents=True, exist_ok=True)
        joblib.dump({"model": self.model, "label_names": self.label_names}, path)

    def predict(self, segments: list[Segment], end_elevated: bool) -> str:
        if self.model is None:
            raise RuntimeError("ML model not loaded")
        x = segments_to_vector(segments, end_elevated).reshape(1, -1)
        pred = self.model.predict(x)[0]
        if isinstance(pred, (int, np.integer)):
            return self.label_names[int(pred)]
        return str(pred)


def train_random_forest(
    X: np.ndarray,
    y: np.ndarray,
    random_state: int = 42,
) -> ClipMLClassifier:
    from sklearn.ensemble import RandomForestClassifier

    clf = RandomForestClassifier(
        n_estimators=200,
        max_depth=6,
        random_state=random_state,
        class_weight="balanced",
    )
    clf.fit(X, y)
    # store string labels if y is strings
    labels = sorted(set(y.tolist())) if y.dtype == object or isinstance(y[0], str) else LABELS
    return ClipMLClassifier(model=clf, label_names=list(labels))


def feature_importance(clf: ClipMLClassifier) -> dict[str, float]:
    model = clf.model
    if not hasattr(model, "feature_importances_"):
        return {}
    return {
        name: float(v)
        for name, v in zip(FEATURE_NAMES, model.feature_importances_, strict=False)
    }


def save_importance(path: str | Path, imp: dict[str, float]) -> None:
    Path(path).write_text(json.dumps(imp, indent=2), encoding="utf-8")
