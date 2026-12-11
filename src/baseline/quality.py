"""Baseline calibration quality checks (Phase 6)."""

from __future__ import annotations

from typing import Any

import numpy as np


def assess_baseline_quality(
    xb: np.ndarray,
    mu: np.ndarray,
    sigma: np.ndarray,
    config: dict[str, Any],
    valid_ratio_in_window: float,
) -> list[str]:
    """Return human-readable warnings if calibration looks contaminated."""
    q = config.get("baseline", {}).get("quality", {})
    warnings: list[str] = []

    min_valid = float(q.get("min_valid_ratio", 0.7))
    if valid_ratio_in_window < min_valid:
        warnings.append(
            f"Baseline valid-frame ratio low ({valid_ratio_in_window:.2f} < {min_valid})."
        )

    if bool(q.get("warn_high_mean_std", True)):
        mean_abs_mu = float(np.mean(np.abs(mu)) + 1e-6)
        mean_sigma = float(np.mean(sigma))
        ratio = mean_sigma / mean_abs_mu
        max_ratio = float(q.get("max_mean_sigma_to_mu", 2.0))
        if ratio > max_ratio:
            warnings.append(
                "Baseline feature variance looks high; calibration may not be neutral."
            )

    # Mouth aperture proxy (landmark feature dim 1 = mouth_h when using landmarks).
    # Set mouth_height_dim < 0 to skip (e.g. FER embedding / emotion_logits features).
    mouth_dim = int(q.get("mouth_height_dim", 1))
    max_mouth = float(q.get("max_mean_mouth_height", 0.22))
    if mouth_dim >= 0 and mouth_dim < xb.shape[1]:
        mean_mouth = float(np.mean(xb[:, mouth_dim]))
        if mean_mouth > max_mouth:
            warnings.append(
                f"Baseline mouth-height feature high ({mean_mouth:.3f} > {max_mouth}); "
                "calibration may include expression."
            )

    # Temporal instability inside calibration window
    max_frame_std = float(q.get("max_feature_temporal_std", 0.05))
    # use mean across dims of per-dim std already in sigma; also check frame-to-frame
    if xb.shape[0] >= 3:
        diffs = np.linalg.norm(np.diff(xb, axis=0), axis=1)
        mean_jump = float(np.mean(diffs))
        if mean_jump > max_frame_std:
            warnings.append(
                f"Baseline temporal jitter high (mean Δ={mean_jump:.4f}); "
                "consider a calmer calibration window."
            )

    return warnings
