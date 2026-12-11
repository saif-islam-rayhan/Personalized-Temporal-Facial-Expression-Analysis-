#!/usr/bin/env python3
"""Phase 6 ablation: personal baseline vs global_clip on smoke taxonomy cases."""

from __future__ import annotations

import csv
from pathlib import Path

import numpy as np

from src.baseline import save_global_prior
from src.face import FaceTracker
from src.features import build_extractor
from src.features.interpolate import interpolate_short_gaps
from src.io_utils import deep_update, ensure_dir, load_config
from src.pipeline import run_from_features

_MOUTH_DIMS = (0, 1, 15)


def inject(X, fps, spans, strength=0.35):
    Y = X.copy()
    for a, b in spans:
        Y[int(round(a * fps)) : int(round(b * fps)), list(_MOUTH_DIMS)] += strength
    return Y


def extract_X(video: Path, cfg: dict):
    from src.io_utils import load_video

    frames, fps = load_video(video)
    runtime = dict(cfg)
    runtime["_runtime_fps"] = fps
    tracker = FaceTracker(runtime)
    try:
        face = tracker.process(frames)
    finally:
        tracker.close()
    from src.face.quality import apply_landmark_gates

    valid, _ = apply_landmark_gates(face.landmarks, face.valid, cfg)
    ex = build_extractor("landmarks", cfg)
    X = ex.transform_landmarks(face.landmarks, valid)
    X, valid = interpolate_short_gaps(
        X, valid, fps, float(cfg.get("face", {}).get("max_missing_interp_seconds", 0.2))
    )
    return X, valid, fps


def main() -> int:
    root = Path("data/raw/smoke")
    out_root = ensure_dir("experiments/ablations/personal_vs_global")
    cfg = load_config("configs/default.yaml")

    cases = [
        ("smoke_transient.mp4", [(8.2, 9.0)], "Transient"),
        ("smoke_persistent.mp4", [(8.5, 14.0)], "Persistent"),
        ("smoke_recurrent.mp4", [(9.0, 9.8), (12.0, 12.9)], "Recurrent"),
    ]

    # Build a global prior from the first clip's personal baseline window (neutral-ish).
    X0, v0, fps0 = extract_X(root / cases[0][0], cfg)
    from src.baseline import fit_baseline

    personal0 = fit_baseline(X0, v0, fps0, cfg)
    prior_path = out_root / "global_prior.json"
    save_global_prior(prior_path, personal0.mu, personal0.sigma, meta={"source": cases[0][0]})

    rows = []
    for name, spans, expect in cases:
        X, valid, fps = extract_X(root / name, cfg)
        X = inject(X, fps, spans)

        for mode in ("personal", "global_clip", "global_prior"):
            c = deep_update(cfg, {"baseline": {"mode": mode, "global_prior_path": str(prior_path)}})
            r = run_from_features(
                X,
                valid,
                fps,
                c,
                video_path=str(root / name),
                output_dir=out_root / mode / Path(name).stem,
                clip_id=f"{Path(name).stem}_{mode}",
            )
            rows.append(
                {
                    "clip": name,
                    "mode": mode,
                    "expect": expect,
                    "pred": r.clip_class,
                    "match": int(r.clip_class == expect),
                    "tau": r.tau,
                    "K": r.aggregates["K"],
                    "D_max": r.aggregates["D_max"],
                    "stability": r.stability_tag or "",
                    "warnings": "|".join(r.warnings),
                }
            )
            print(f"{name:22s} mode={mode:12s} pred={r.clip_class:14s} expect={expect}")

    csv_path = out_root / "summary.csv"
    with csv_path.open("w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
        w.writeheader()
        w.writerows(rows)
    print(f"Wrote {csv_path}")

    # Personal should match all three on this controlled injection setup.
    personal_ok = all(r["match"] == 1 for r in rows if r["mode"] == "personal")
    return 0 if personal_ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
