#!/usr/bin/env python3
"""Build synthetic expression-change videos from a still face photo (MVP smoke tests)."""

from __future__ import annotations

import argparse
from pathlib import Path

import cv2
import numpy as np


def mouth_warp(frame: np.ndarray, strength: float) -> np.ndarray:
    """Pull lower-mid face downward/outward to fake a mouth expression change."""
    if strength <= 1e-6:
        return frame
    h, w = frame.shape[:2]
    # Focus on lower face band
    y0, y1 = int(0.55 * h), int(0.92 * h)
    x0, x1 = int(0.25 * w), int(0.75 * w)
    out = frame.copy()
    roi = frame[y0:y1, x0:x1]
    rh, rw = roi.shape[:2]
    map_x = np.repeat(np.arange(rw)[None, :], rh, axis=0).astype(np.float32)
    map_y = np.repeat(np.arange(rh)[:, None], rw, axis=1).astype(np.float32)
    cy, cx = rh / 2.0, rw / 2.0
    yy = (map_y - cy) / max(cy, 1.0)
    xx = (map_x - cx) / max(cx, 1.0)
    # Vertical stretch + slight corner lift
    map_y = map_y + strength * 28.0 * (1.0 - np.clip(np.abs(yy), 0, 1)) * (yy > -0.35)
    map_x = map_x + strength * 18.0 * xx * np.clip(1.0 - np.abs(yy), 0, 1)
    # Extra lower-lip pull
    map_y = map_y + strength * 16.0 * np.clip(yy, 0, 1)
    warped = cv2.remap(
        roi,
        map_x,
        map_y,
        interpolation=cv2.INTER_LINEAR,
        borderMode=cv2.BORDER_REFLECT,
    )
    out[y0:y1, x0:x1] = warped
    return out


def write_clip(
    src: np.ndarray,
    out_path: Path,
    fps: float,
    total_s: float,
    elevate_spans: list[tuple[float, float, float]],
) -> None:
    """elevate_spans: list of (start_s, end_s, strength)."""
    out_path.parent.mkdir(parents=True, exist_ok=True)
    h, w = src.shape[:2]
    fourcc = cv2.VideoWriter_fourcc(*"mp4v")
    writer = cv2.VideoWriter(str(out_path), fourcc, fps, (w, h))
    n = int(round(total_s * fps))
    for i in range(n):
        t = i / fps
        strength = 0.0
        for a, b, s in elevate_spans:
            if a <= t < b:
                strength = max(strength, s)
        frame = mouth_warp(src, strength)
        writer.write(frame)
    writer.release()


def main() -> None:
    p = argparse.ArgumentParser()
    p.add_argument("--image", default="data/raw/smoke/portrait.jpg")
    p.add_argument("--outdir", default="data/raw/smoke")
    p.add_argument("--fps", type=float, default=10.0)
    args = p.parse_args()

    img = cv2.imread(args.image)
    if img is None:
        raise SystemExit(f"Cannot read image: {args.image}")
    # Keep processing light
    if max(img.shape[:2]) > 640:
        scale = 640 / max(img.shape[:2])
        img = cv2.resize(img, (int(img.shape[1] * scale), int(img.shape[0] * scale)))

    out = Path(args.outdir)
    fps = args.fps

    write_clip(
        img,
        out / "smoke_transient.mp4",
        fps,
        total_s=12.0,
        elevate_spans=[(8.2, 9.0, 1.0)],
    )
    write_clip(
        img,
        out / "smoke_persistent.mp4",
        fps,
        total_s=14.0,
        elevate_spans=[(8.5, 14.0, 1.0)],
    )
    write_clip(
        img,
        out / "smoke_recurrent.mp4",
        fps,
        total_s=16.0,
        elevate_spans=[(9.0, 9.8, 1.0), (12.0, 12.9, 1.0)],
    )
    print(f"Wrote smoke videos under {out.resolve()}")


if __name__ == "__main__":
    main()
