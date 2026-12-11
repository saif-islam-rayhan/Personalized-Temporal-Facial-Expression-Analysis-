"""Baseline-relative deviation, smoothing, and thresholding."""

from __future__ import annotations

from typing import Any

import numpy as np

from src.types import BaselineModel, DeviationSeries


def _moving_average(x: np.ndarray, window: int) -> np.ndarray:
    if window <= 1:
        return x.copy()
    window = int(window)
    if window % 2 == 0:
        window += 1
    pad = window // 2
    xp = np.pad(x, (pad, pad), mode="edge")
    kernel = np.ones(window, dtype=float) / window
    # NaN-safe: replace NaN with local interp-ish via nan_to_num for filter then restore
    nan_mask = ~np.isfinite(x)
    x_fill = x.copy()
    if np.any(nan_mask):
        idx = np.arange(len(x))
        good = np.isfinite(x)
        if np.sum(good) >= 2:
            x_fill[nan_mask] = np.interp(idx[nan_mask], idx[good], x[good])
        else:
            x_fill[nan_mask] = 0.0
    xp = np.pad(x_fill, (pad, pad), mode="edge")
    smooth = np.convolve(xp, kernel, mode="valid")
    smooth[nan_mask] = np.nan
    return smooth


def _median_filter(x: np.ndarray, window: int) -> np.ndarray:
    if window <= 1:
        return x.copy()
    window = int(window)
    if window % 2 == 0:
        window += 1
    pad = window // 2
    nan_mask = ~np.isfinite(x)
    x_fill = x.copy()
    if np.any(nan_mask):
        idx = np.arange(len(x))
        good = np.isfinite(x)
        if np.sum(good) >= 2:
            x_fill[nan_mask] = np.interp(idx[nan_mask], idx[good], x[good])
        else:
            x_fill[nan_mask] = 0.0
    xp = np.pad(x_fill, (pad, pad), mode="edge")
    out = np.empty_like(x_fill, dtype=float)
    for i in range(len(x_fill)):
        out[i] = np.median(xp[i : i + window])
    out[nan_mask] = np.nan
    return out


def compute_deviation(
    X: np.ndarray,
    valid: np.ndarray,
    baseline: BaselineModel,
    config: dict[str, Any],
    fps: float,
) -> DeviationSeries:
    X = np.asarray(X, dtype=float)
    valid = np.asarray(valid, dtype=bool)
    metric = config.get("deviation", {}).get("metric", "zscore_l2")
    T = X.shape[0]
    d = np.full(T, np.nan, dtype=float)

    mu, sigma = baseline.mu, baseline.sigma
    for t in range(T):
        if not valid[t] or not np.all(np.isfinite(X[t])):
            continue
        if metric == "zscore_l2":
            z = (X[t] - mu) / sigma
            d[t] = float(np.linalg.norm(z))
        elif metric == "cosine":
            a, b = X[t], mu
            na, nb = np.linalg.norm(a), np.linalg.norm(b)
            if na < 1e-12 or nb < 1e-12:
                d[t] = 0.0
            else:
                d[t] = float(1.0 - np.dot(a, b) / (na * nb))
        else:
            raise ValueError(f"Unsupported deviation.metric: {metric}")

    smooth_cfg = config.get("deviation", {}).get("smooth", {})
    win_s = float(smooth_cfg.get("window_seconds", 0.5))
    win = max(1, int(round(win_s * fps)))
    method = smooth_cfg.get("method", "moving_average")
    if method == "median":
        d_smooth = _median_filter(d, win)
    else:
        d_smooth = _moving_average(d, win)

    # Threshold from baseline frame deviations (smoothed)
    b_idx = [i for i in baseline.frame_indices if np.isfinite(d_smooth[i])]
    if len(b_idx) < 2:
        b_idx = [i for i in range(T) if np.isfinite(d_smooth[i])][: max(2, int(fps))]
    dB = d_smooth[b_idx]
    thr_cfg = config.get("threshold", {})
    q = float(thr_cfg.get("percentile", 95))
    k = float(thr_cfg.get("k_std", 1.0))
    tau = float(np.percentile(dB, q) + k * np.std(dB, ddof=1 if len(dB) > 1 else 0))

    elevated = np.zeros(T, dtype=bool)
    finite = np.isfinite(d_smooth)
    elevated[finite] = d_smooth[finite] > tau

    return DeviationSeries(d=d, d_smooth=d_smooth, tau=tau, elevated=elevated)
