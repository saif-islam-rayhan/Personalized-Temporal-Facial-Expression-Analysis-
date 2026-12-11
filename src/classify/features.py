"""Clip-level feature vector from elevated segments (for ML classifier)."""

from __future__ import annotations

import numpy as np

from src.types import Segment

FEATURE_NAMES = [
    "K",
    "D_max",
    "D_sum",
    "D_mean",
    "M_peak",
    "M_mean",
    "stab_mean",
    "N_return",
    "return_ratio",
    "end_elevated",
]


def segments_to_vector(segments: list[Segment], end_elevated: bool) -> np.ndarray:
    if not segments:
        return np.zeros(len(FEATURE_NAMES), dtype=float)
    durs = np.array([s.duration_s for s in segments], dtype=float)
    peaks = np.array([s.peak for s in segments], dtype=float)
    means = np.array([s.mean for s in segments], dtype=float)
    stabs = np.array([s.stability_std for s in segments], dtype=float)
    n_ret = sum(1 for s in segments if s.returned_to_baseline)
    k = len(segments)
    return np.array(
        [
            float(k),
            float(durs.max()),
            float(durs.sum()),
            float(durs.mean()),
            float(peaks.max()),
            float(means.mean()),
            float(stabs.mean()),
            float(n_ret),
            float(n_ret) / float(k),
            1.0 if end_elevated else 0.0,
        ],
        dtype=float,
    )
