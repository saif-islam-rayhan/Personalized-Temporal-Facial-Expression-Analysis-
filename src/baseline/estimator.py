"""Personal / global baseline estimation from a calibration window."""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any

import numpy as np

from src.baseline.quality import assess_baseline_quality
from src.types import BaselineModel


def _sigma_floor(mu: np.ndarray, sigma: np.ndarray, config: dict[str, Any]) -> np.ndarray:
    eps = float(config.get("baseline", {}).get("eps", 1e-6))
    rel_floor = float(config.get("baseline", {}).get("min_sigma_ratio", 0.02))
    abs_floor = float(config.get("baseline", {}).get("min_sigma_abs", 1e-3))
    sigma = np.maximum(sigma, eps)
    sigma = np.maximum(sigma, abs_floor)
    sigma = np.maximum(sigma, rel_floor * np.maximum(np.abs(mu), abs_floor))
    return sigma


def _fit_stats(xb: np.ndarray, config: dict[str, Any]) -> tuple[np.ndarray, np.ndarray]:
    mu = np.mean(xb, axis=0)
    sigma = np.std(xb, axis=0, ddof=1 if xb.shape[0] > 1 else 0)
    return mu, _sigma_floor(mu, sigma, config)


def load_global_prior(path: str | Path) -> tuple[np.ndarray, np.ndarray]:
    data = json.loads(Path(path).read_text(encoding="utf-8"))
    mu = np.asarray(data["mu"], dtype=float)
    sigma = np.asarray(data["sigma"], dtype=float)
    if mu.shape != sigma.shape:
        raise ValueError("Global prior mu/sigma shape mismatch")
    return mu, sigma


def save_global_prior(path: str | Path, mu: np.ndarray, sigma: np.ndarray, meta: dict | None = None) -> None:
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    payload = {
        "mu": np.asarray(mu, dtype=float).tolist(),
        "sigma": np.asarray(sigma, dtype=float).tolist(),
        "meta": meta or {},
    }
    path.write_text(json.dumps(payload, indent=2), encoding="utf-8")


def fit_baseline(
    X: np.ndarray,
    valid: np.ndarray,
    fps: float,
    config: dict[str, Any],
    override_interval: tuple[float, float] | None = None,
) -> BaselineModel:
    """Fit μ, σ.

    Modes (``baseline.mode``):
      - ``personal``: leading / manual calibration window (default)
      - ``global_clip``: all valid frames in the clip (non-personalized ablation)
      - ``global_prior``: load mu/sigma from ``baseline.global_prior_path``
    """
    X = np.asarray(X, dtype=float)
    valid = np.asarray(valid, dtype=bool)
    if X.ndim != 2:
        raise ValueError("X must be (T, D)")
    t_frames = X.shape[0]
    bcfg = config.get("baseline", {})
    mode = str(bcfg.get("mode", "personal")).lower()
    cal_s = float(bcfg.get("calibration_seconds", 8.0))
    warnings: list[str] = []

    if mode == "global_prior":
        prior_path = bcfg.get("global_prior_path")
        if not prior_path:
            raise ValueError("baseline.mode=global_prior requires baseline.global_prior_path")
        mu, sigma = load_global_prior(prior_path)
        sigma = _sigma_floor(mu, sigma, config)
        if mu.shape[0] != X.shape[1]:
            raise ValueError(
                f"Global prior dim {mu.shape[0]} != feature dim {X.shape[1]}"
            )
        warnings.append(f"Using global prior baseline from {prior_path}")
        return BaselineModel(
            mu=mu,
            sigma=sigma,
            frame_indices=[],
            start_s=0.0,
            end_s=0.0,
            warnings=warnings,
        )

    if mode == "global_clip":
        indices = [t for t in range(t_frames) if valid[t] and np.all(np.isfinite(X[t]))]
        start_s, end_s = 0.0, (t_frames / fps if fps > 0 else 0.0)
        warnings.append("Using global_clip baseline (all valid frames; ablation mode).")
    else:
        # personal
        if override_interval is not None:
            start_s, end_s = override_interval
            start_f = max(0, int(round(start_s * fps)))
            end_f = min(t_frames, int(round(end_s * fps)))
        else:
            start_f = 0
            end_f = min(t_frames, int(round(cal_s * fps)))
            start_s = 0.0
            end_s = end_f / fps if fps > 0 else 0.0
        indices = [
            t for t in range(start_f, end_f) if valid[t] and np.all(np.isfinite(X[t]))
        ]

    if len(indices) < 2:
        raise RuntimeError(
            "Baseline window has fewer than 2 valid frames. "
            "Provide a longer/cleaner calibration or override interval."
        )

    xb = X[indices]
    mu, sigma = _fit_stats(xb, config)

    window_len = max(1, (indices[-1] - indices[0] + 1) if mode != "global_clip" else t_frames)
    if mode == "personal":
        # ratio relative to intended calibration span
        intended = max(1, int(round((end_s - start_s) * fps)) if end_s > start_s else len(indices))
        valid_ratio = len(indices) / float(intended)
    else:
        valid_ratio = len(indices) / float(max(1, t_frames))

    warnings.extend(
        assess_baseline_quality(xb, mu, sigma, config, valid_ratio_in_window=valid_ratio)
    )

    return BaselineModel(
        mu=mu,
        sigma=sigma,
        frame_indices=indices,
        start_s=float(start_s),
        end_s=float(end_s),
        warnings=warnings,
    )
