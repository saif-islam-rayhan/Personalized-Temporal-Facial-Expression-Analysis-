"""Feature extractor factory and protocol."""

from __future__ import annotations

from typing import Any, Protocol

import numpy as np


class FeatureExtractor(Protocol):
    def fit_or_load(self) -> None: ...

    def transform(
        self, crops: list[np.ndarray | None], valid: np.ndarray
    ) -> np.ndarray: ...


def build_extractor(feature_type: str, config: dict[str, Any]) -> FeatureExtractor:
    feature_type = (feature_type or "landmarks").lower()
    if feature_type == "landmarks":
        from .landmarks import LandmarkGeometryExtractor

        return LandmarkGeometryExtractor(config)
    if feature_type in {"embedding", "emotion_logits"}:
        from .embedding import EmbeddingExtractor

        return EmbeddingExtractor(config, mode=feature_type)
    if feature_type == "au":
        from .au import AUExtractor

        return AUExtractor(config)
    raise ValueError(f"Unknown features.type: {feature_type}")
