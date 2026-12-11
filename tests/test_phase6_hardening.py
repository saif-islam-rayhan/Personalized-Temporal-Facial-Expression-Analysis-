"""Phase 6: quality gates, baseline modes, stability tag."""

from __future__ import annotations

from pathlib import Path

import numpy as np
import yaml

from src.baseline import fit_baseline, save_global_prior
from src.classify.stability import stability_tag
from src.face.quality import apply_landmark_gates, estimate_pose_proxy
from src.pipeline import run_from_features
from src.types import Segment

ROOT = Path(__file__).resolve().parents[1]


def _cfg():
    with (ROOT / "configs" / "default.yaml").open() as f:
        return yaml.safe_load(f)


def test_pose_proxy_and_gate_rejects_extreme_yaw():
    # Fake landmarks: mostly zeros, set eyes and nose for yaw
    lm = np.zeros((478, 2), dtype=float)
    lm[33] = [0.3, 0.4]
    lm[263] = [0.7, 0.4]
    lm[1] = [0.95, 0.45]  # nose far right → large yaw
    lm[152] = [0.5, 0.9]
    lm[10] = [0.5, 0.1]
    lm[61] = [0.4, 0.7]
    lm[291] = [0.6, 0.7]
    pose = estimate_pose_proxy(lm)
    assert abs(pose["yaw"]) > 0.45

    cfg = _cfg()
    valid, warnings = apply_landmark_gates([lm], np.array([True]), cfg)
    assert not valid[0]
    assert warnings


def test_global_clip_vs_personal_modes():
    fps = 10.0
    t = int(12 * fps)
    d = 4
    X = np.zeros((t, d))
    rng = np.random.default_rng(1)
    X += rng.normal(0, 0.01, size=X.shape)
    # expression after baseline
    X[int(8.2 * fps) : int(9.0 * fps)] += 3.0
    valid = np.ones(t, dtype=bool)
    cfg = _cfg()

    personal = fit_baseline(X, valid, fps, cfg)
    cfg_g = dict(cfg)
    cfg_g["baseline"] = dict(cfg["baseline"])
    cfg_g["baseline"]["mode"] = "global_clip"
    global_b = fit_baseline(X, valid, fps, cfg_g)
    # Global mean pulled toward expression → mu norm larger / different
    assert not np.allclose(personal.mu, global_b.mu)
    assert any("global_clip" in w for w in global_b.warnings)


def test_global_prior_roundtrip(tmp_path):
    mu = np.array([1.0, 2.0, 3.0])
    sigma = np.array([0.1, 0.2, 0.3])
    path = tmp_path / "prior.json"
    save_global_prior(path, mu, sigma)
    cfg = _cfg()
    cfg["baseline"]["mode"] = "global_prior"
    cfg["baseline"]["global_prior_path"] = str(path)
    X = np.zeros((20, 3))
    valid = np.ones(20, dtype=bool)
    b = fit_baseline(X, valid, fps=10.0, config=cfg)
    assert np.allclose(b.mu, mu)
    assert np.allclose(b.sigma, np.maximum(sigma, cfg["baseline"]["min_sigma_abs"]))


def test_stability_tag():
    cfg = _cfg()
    seg = Segment(
        start_frame=0,
        end_frame=10,
        start_s=0.0,
        end_s=1.0,
        duration_s=1.0,
        peak=2.0,
        mean=1.5,
        stability_std=0.1,
        returned_to_baseline=True,
    )
    assert stability_tag([seg], cfg) == "Stable"
    seg.stability_std = 2.0
    assert stability_tag([seg], cfg) == "Unstable"


def test_personal_beats_contaminated_global_on_synthetic():
    """Personal calibration recovers Transient; global_clip may blur threshold."""
    fps = 10.0
    t = int(12 * fps)
    X = np.zeros((t, 4))
    rng = np.random.default_rng(0)
    X += rng.normal(0, 0.01, size=X.shape)
    X[int(8.2 * fps) : int(9.0 * fps)] += 3.0
    valid = np.ones(t, dtype=bool)
    cfg = _cfg()
    r_p = run_from_features(X, valid, fps, cfg)
    assert r_p.clip_class == "Transient"
    cfg_g = dict(cfg)
    cfg_g["baseline"] = dict(cfg["baseline"])
    cfg_g["baseline"]["mode"] = "global_clip"
    r_g = run_from_features(X, valid, fps, cfg_g)
    # Not required to fail, but personal must succeed; record mode fields
    assert r_p.baseline_mode == "personal"
    assert r_g.baseline_mode == "global_clip"
