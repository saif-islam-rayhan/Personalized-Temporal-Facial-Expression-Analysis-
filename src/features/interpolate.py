"""Short-gap interpolation for missing feature frames."""

from __future__ import annotations

import numpy as np


def interpolate_short_gaps(
    X: np.ndarray,
    valid: np.ndarray,
    fps: float,
    max_gap_seconds: float,
) -> tuple[np.ndarray, np.ndarray]:
    """Linearly interpolate feature rows across gaps shorter than max_gap_seconds."""
    X = np.asarray(X, dtype=float).copy()
    valid = np.asarray(valid, dtype=bool).copy()
    max_gap = max(1, int(round(max_gap_seconds * fps)))
    t, d = X.shape
    finite_row = valid & np.all(np.isfinite(X), axis=1)

    i = 0
    while i < t:
        if finite_row[i]:
            i += 1
            continue
        # start of gap
        a = i
        while i < t and not finite_row[i]:
            i += 1
        b = i  # first valid after gap (or t)
        gap_len = b - a
        left = a - 1
        right = b if b < t else -1
        if gap_len <= max_gap and left >= 0 and right >= 0 and finite_row[right]:
            for g in range(a, b):
                alpha = (g - left) / float(right - left)
                X[g] = (1 - alpha) * X[left] + alpha * X[right]
                valid[g] = True
    return X, valid
