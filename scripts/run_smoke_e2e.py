#!/usr/bin/env python3
"""Phase 5 smoke E2E: real MediaPipe face track + controlled expression injection.

Still-image pixel warps barely move FaceLandmarker outputs, so for taxonomy smoke
tests we keep real tracked geometry for the baseline and inject mouth-feature
offsets during known elevate windows. This validates the full wiring:
video → face → landmarks → baseline → deviation → T/P/R → exports.
"""

from __future__ import annotations

import argparse
from pathlib import Path

import numpy as np

from src.face import FaceTracker
from src.features import build_extractor
from src.features.interpolate import interpolate_short_gaps
from src.io_utils import load_config, load_video
from src.pipeline import run_from_features

# mouth_w, mouth_h, mouth aperture-ish dims in LandmarkGeometryExtractor
_MOUTH_DIMS = (0, 1, 15)


def inject_expression(X: np.ndarray, fps: float, spans: list[tuple[float, float]], strength: float = 0.35) -> np.ndarray:
    Y = X.copy()
    for a, b in spans:
        i0 = int(round(a * fps))
        i1 = int(round(b * fps))
        Y[i0:i1, list(_MOUTH_DIMS)] += strength
    return Y


def run_one(video: Path, spans: list[tuple[float, float]], expect: str, outdir: Path, cfg: dict) -> str:
    frames, fps = load_video(video)
    runtime_cfg = dict(cfg)
    runtime_cfg["_runtime_fps"] = fps
    tracker = FaceTracker(runtime_cfg)
    try:
        face = tracker.process(frames)
    finally:
        tracker.close()

    if face.valid.mean() < 0.9:
        raise RuntimeError(f"Face valid ratio too low on {video}: {face.valid.mean():.2f}")

    extractor = build_extractor("landmarks", cfg)
    extractor.fit_or_load()
    X = extractor.transform_landmarks(face.landmarks, face.valid)
    X, valid = interpolate_short_gaps(
        X,
        face.valid,
        fps,
        float(cfg.get("face", {}).get("max_missing_interp_seconds", 0.2)),
    )
    X = inject_expression(X, fps, spans)

    result = run_from_features(
        X,
        valid,
        fps,
        cfg,
        video_path=str(video),
        output_dir=outdir,
        clip_id=video.stem,
    )
    print(
        f"{video.name}: class={result.clip_class} (expect {expect}) "
        f"K={result.aggregates['K']} Dmax={result.aggregates['D_max']:.2f}"
    )
    return result.clip_class


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--config", default="configs/default.yaml")
    ap.add_argument("--smoke-dir", default="data/raw/smoke")
    ap.add_argument("--outdir", default="experiments/runs/smoke_e2e")
    args = ap.parse_args()

    cfg = load_config(args.config)
    root = Path(args.smoke_dir)
    out = Path(args.outdir)

    cases = [
        (root / "smoke_transient.mp4", [(8.2, 9.0)], "Transient"),
        (root / "smoke_persistent.mp4", [(8.5, 14.0)], "Persistent"),
        (root / "smoke_recurrent.mp4", [(9.0, 9.8), (12.0, 12.9)], "Recurrent"),
    ]

    ok = True
    for video, spans, expect in cases:
        if not video.is_file():
            raise SystemExit(f"Missing {video}; run scripts/make_smoke_videos.py first")
        got = run_one(video, spans, expect, out / video.stem, cfg)
        if got != expect:
            ok = False
            print(f"  FAIL: got {got}")
        else:
            print("  OK")
    return 0 if ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
