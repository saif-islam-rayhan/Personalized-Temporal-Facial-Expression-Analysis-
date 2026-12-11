"""Choose rules or ML classifier from config."""

from __future__ import annotations

from typing import Any

from src.classify.ml import ClipMLClassifier
from src.classify.rules import classify_tpr as classify_rules
from src.types import Segment

_ML_CACHE: dict[str, ClipMLClassifier] = {}


def classify_tpr(
    segments: list[Segment],
    end_elevated: bool,
    config: dict[str, Any],
) -> str:
    backend = str(config.get("taxonomy", {}).get("backend", "rules")).lower()
    if backend in {"rules", "rule", "deterministic"}:
        return classify_rules(segments, end_elevated, config)

    if backend in {"ml", "rf", "sklearn"}:
        model_path = config.get("taxonomy", {}).get("ml_model_path", "models/clip_rf.joblib")
        if model_path not in _ML_CACHE:
            _ML_CACHE[model_path] = ClipMLClassifier.load(model_path)
        return _ML_CACHE[model_path].predict(segments, end_elevated)

    raise ValueError(f"Unknown taxonomy.backend: {backend}")
