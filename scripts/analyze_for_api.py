#!/usr/bin/env python3
"""CLI bridge for Laravel: analyze video and print JSON on stdout."""

from __future__ import annotations

import argparse
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from src.io_utils import deep_update, load_config, load_config_with_overlay
from src.pipeline import run_pipeline

FER_OVERLAY = ROOT / "configs" / "fer_embedding.yaml"


def normalize_video(video: Path, outdir: Path) -> Path:
    """Browser camera recordings (.webm from MediaRecorder) have no reliable frame rate:
    re-encode them (and any file OpenCV reports a nonsense fps for) to constant 15 fps MP4."""
    import cv2

    cap = cv2.VideoCapture(str(video))
    fps = float(cap.get(cv2.CAP_PROP_FPS) or 0.0)
    cap.release()
    if video.suffix.lower() not in {".webm", ".mkv"} and 1.0 < fps <= 120.0:
        return video
    dst = outdir / "_input_15fps.mp4"
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", str(video), "-an", "-vf", "fps=15",
                    "-c:v", "libx264", "-preset", "veryfast", "-crf", "20", "-pix_fmt", "yuv420p", str(dst)],
                   check=True)
    return dst


def main() -> int:
    p = argparse.ArgumentParser()
    p.add_argument("--video", required=True)
    p.add_argument("--outdir", required=True)
    p.add_argument("--config", default=str(ROOT / "configs" / "default.yaml"))
    p.add_argument("--overlay", default=None)
    p.add_argument(
        "--feature-backend",
        choices=["fer", "landmarks"],
        default="fer",
        help="fer = ImageNet ResNet18 fine-tuned on FER-2013 logits; landmarks = geometry",
    )
    p.add_argument("--baseline-mode", default="personal")
    p.add_argument("--baseline-seconds", type=float, default=8.0)
    p.add_argument("--smooth", default="moving_average")
    p.add_argument("--clip-id", default="api_job")
    p.add_argument("--subject-id", default=None)
    args = p.parse_args()

    overlay = args.overlay
    if overlay is None and args.feature_backend == "fer":
        overlay = str(FER_OVERLAY)

    if overlay:
        cfg = load_config_with_overlay(args.config, overlay)
    else:
        cfg = load_config(args.config)

    cfg = deep_update(
        cfg,
        {
            "baseline": {
                "mode": args.baseline_mode,
                "calibration_seconds": float(args.baseline_seconds),
            },
            "deviation": {"smooth": {"method": args.smooth}},
        },
    )

    outdir = Path(args.outdir)
    outdir.mkdir(parents=True, exist_ok=True)

    try:
        video = normalize_video(Path(args.video), outdir)
        result = run_pipeline(
            video_path=str(video),
            config=cfg,
            output_dir=outdir,
            subject_id=args.subject_id,
            clip_id=args.clip_id,
        )
    except Exception as e:
        print(json.dumps({"ok": False, "error": str(e)}))
        return 1

    stem = args.clip_id
    payload = {
        "ok": True,
        "result": result.to_json_dict(),
        "feature_backend": args.feature_backend,
        "artifacts": {
            "json": str(outdir / f"{stem}_result.json"),
            "csv": str(outdir / f"{stem}_segments.csv"),
            "timeline": str(outdir / f"{stem}_timeline.png"),
        },
    }
    print(json.dumps(payload))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
