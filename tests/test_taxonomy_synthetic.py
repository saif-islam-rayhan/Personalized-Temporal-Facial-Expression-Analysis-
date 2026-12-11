"""Synthetic deviation scenarios → Transient / Persistent / Recurrent."""

from __future__ import annotations

import numpy as np
import yaml
from pathlib import Path

from src.pipeline import run_from_features


ROOT = Path(__file__).resolve().parents[1]


def _config():
    with (ROOT / "configs" / "default.yaml").open() as f:
        return yaml.safe_load(f)


def _features_from_deviation_pattern(elevated_mask: np.ndarray, d: int = 4) -> tuple[np.ndarray, np.ndarray]:
    """Build simple features where elevated frames move away from origin baseline."""
    t = len(elevated_mask)
    X = np.zeros((t, d), dtype=float)
    # baseline-ish small noise
    rng = np.random.default_rng(0)
    X += rng.normal(0, 0.01, size=X.shape)
    X[elevated_mask] += 3.0  # strong shift
    valid = np.ones(t, dtype=bool)
    return X, valid


def test_transient():
    fps = 10.0
    # 8s baseline + 0.8s elevated + return
    t = int(12 * fps)
    elev = np.zeros(t, dtype=bool)
    elev[int(8.2 * fps) : int(9.0 * fps)] = True
    X, valid = _features_from_deviation_pattern(elev)
    cfg = _config()
    cfg["baseline"]["calibration_seconds"] = 8.0
    result = run_from_features(X, valid, fps, cfg, clip_id="syn_transient")
    assert result.clip_class == "Transient"


def test_persistent():
    fps = 10.0
    t = int(14 * fps)
    elev = np.zeros(t, dtype=bool)
    elev[int(8.5 * fps) :] = True  # long hold to end
    X, valid = _features_from_deviation_pattern(elev)
    cfg = _config()
    result = run_from_features(X, valid, fps, cfg, clip_id="syn_persistent")
    assert result.clip_class == "Persistent"


def test_recurrent():
    fps = 10.0
    t = int(16 * fps)
    elev = np.zeros(t, dtype=bool)
    elev[int(9.0 * fps) : int(9.8 * fps)] = True
    elev[int(12.0 * fps) : int(12.9 * fps)] = True
    X, valid = _features_from_deviation_pattern(elev)
    cfg = _config()
    result = run_from_features(X, valid, fps, cfg, clip_id="syn_recurrent")
    assert result.clip_class == "Recurrent"


def test_baseline_stable_no_change():
    fps = 10.0
    t = int(10 * fps)
    elev = np.zeros(t, dtype=bool)
    X, valid = _features_from_deviation_pattern(elev)
    cfg = _config()
    result = run_from_features(X, valid, fps, cfg)
    assert result.clip_class == "BaselineStable"


def test_min_duration_filters_micro_spike():
    """With smoothing off, a 1-frame spike is removed by T_min."""
    fps = 10.0
    t = int(10 * fps)
    elev = np.zeros(t, dtype=bool)
    elev[int(8.5 * fps)] = True
    X, valid = _features_from_deviation_pattern(elev)
    cfg = _config()
    cfg["deviation"]["smooth"]["window_seconds"] = 0.0
    result = run_from_features(X, valid, fps, cfg)
    assert result.clip_class == "BaselineStable"
    assert result.aggregates["K"] == 0
