"""Action Unit feature backend (OpenFace / precomputed DISFA) — Phase 5+."""

from __future__ import annotations

from typing import Any

import numpy as np


class AUExtractor:
    def __init__(self, config: dict[str, Any]):
        self.config = config

    def fit_or_load(self) -> None:
        return None

    def transform(
        self, crops: list[np.ndarray | None], valid: np.ndarray
    ) -> np.ndarray:
        raise NotImplementedError(
            "AUExtractor: wire OpenFace or load precomputed AU CSV in Phase 5/6."
        )

    def transform_from_array(self, au: np.ndarray, valid: np.ndarray) -> np.ndarray:
        """Offline path: AU already extracted (e.g. DISFA labels)."""
        X = np.asarray(au, dtype=float)
        if X.ndim != 2:
            raise ValueError("AU array must be (T, D)")
        out = X.copy()
        out[~np.asarray(valid, dtype=bool)] = np.nan
        return out
