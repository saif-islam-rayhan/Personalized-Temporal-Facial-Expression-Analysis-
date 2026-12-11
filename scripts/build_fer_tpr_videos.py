#!/usr/bin/env python3
"""Build Transient / Persistent / Recurrent videos from public FER-2013 faces.

Uses Neutral frames for the personal baseline window and Happy frames for
elevated expression windows so the fine-tuned FER embedding path can prove
baseline-relative T/P/R classification end-to-end.
"""

from __future__ import annotations

import argparse
import csv
import io
import json
import zipfile
from pathlib import Path

import cv2
import numpy as np

ROOT = Path(__file__).resolve().parents[1]
EMOTION = {"Angry": 0, "Disgust": 1, "Fear": 2, "Happy": 3, "Sad": 4, "Surprise": 5, "Neutral": 6}


def load_by_emotion(zip_path: Path, needed: dict[int, int], seed: int = 42) -> dict[int, list[np.ndarray]]:
    rng = np.random.default_rng(seed)
    buckets: dict[int, list[np.ndarray]] = {k: [] for k in needed}
    with zipfile.ZipFile(zip_path) as zf:
        name = [n for n in zf.namelist() if n.endswith(".csv")][0]
        with zf.open(name) as fh:
            reader = csv.DictReader(io.TextIOWrapper(fh, encoding="utf-8"))
            for row in reader:
                e = int(row["emotion"])
                if e not in needed or len(buckets[e]) >= needed[e] * 3:
                    continue
                pix = np.asarray(row["pixels"].split(), dtype=np.uint8)
                if pix.size != 48 * 48:
                    continue
                buckets[e].append(pix.reshape(48, 48))
                if all(len(buckets[k]) >= needed[k] * 3 for k in needed):
                    break
    out: dict[int, list[np.ndarray]] = {}
    for e, n in needed.items():
        if len(buckets[e]) < n:
            raise SystemExit(f"Need {n} FER images for emotion={e}, got {len(buckets[e])}")
        idx = rng.choice(len(buckets[e]), size=n, replace=False)
        out[e] = [buckets[e][i] for i in idx]
    return out


def face_canvas(gray48: np.ndarray, size: int = 224) -> np.ndarray:
    """Upscale FER 48x48 crop to a face-only BGR frame (no border).

    Used with ``face.mode: direct_crop`` so the fine-tuned ResNet sees the
    same tight face region it was trained on.
    """
    g = cv2.resize(gray48, (size, size), interpolation=cv2.INTER_CUBIC)
    return cv2.cvtColor(g, cv2.COLOR_GRAY2BGR)


def write_pattern(
    neutral: np.ndarray,
    happy: np.ndarray,
    out_path: Path,
    fps: float,
    total_s: float,
    elevate_spans: list[tuple[float, float]],
    cal_s: float,
    seed: int = 0,
) -> dict:
    """Same identity-like Neutral/Happy stills; tiny noise only for sigma floor.

    Using many unrelated FER faces made Happy→Happy jumps look like returns to
    baseline and shattered Persistent into Recurrent.
    """
    rng = np.random.default_rng(seed)
    out_path.parent.mkdir(parents=True, exist_ok=True)
    sample = face_canvas(neutral)
    h, w = sample.shape[:2]
    writer = cv2.VideoWriter(str(out_path), cv2.VideoWriter_fourcc(*"mp4v"), fps, (w, h))
    n = int(round(total_s * fps))
    for i in range(n):
        t = i / fps
        elevated = any(a <= t < b for a, b in elevate_spans)
        canvas = face_canvas(happy if elevated else neutral)
        # Minimal photometric jitter (keeps personal sigma small but non-zero)
        noise = rng.integers(-1, 2, size=canvas.shape, dtype=np.int16)
        canvas = np.clip(canvas.astype(np.int16) + noise, 0, 255).astype(np.uint8)
        writer.write(canvas)
    writer.release()
    return {
        "path": str(out_path),
        "fps": fps,
        "total_s": total_s,
        "calibration_seconds": cal_s,
        "elevate_spans": [{"start_s": a, "end_s": b} for a, b in elevate_spans],
    }


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--zip", default=str(ROOT / "data/raw/fer2013/train.csv.zip"))
    ap.add_argument("--outdir", default=str(ROOT / "data/raw/fer_tpr"))
    ap.add_argument("--fps", type=float, default=10.0)
    ap.add_argument("--seed", type=int, default=42)
    args = ap.parse_args()

    zip_path = Path(args.zip)
    if not zip_path.is_file():
        raise SystemExit(f"Missing FER-2013: {zip_path}. Run scripts/download_fer2013.sh")

    # One Neutral + one Happy still → personal baseline vs clear deviation
    imgs = load_by_emotion(zip_path, {EMOTION["Neutral"]: 8, EMOTION["Happy"]: 8}, seed=args.seed)
    neu, hap = imgs[EMOTION["Neutral"]][0], imgs[EMOTION["Happy"]][0]
    out = Path(args.outdir)
    fps = args.fps
    cal_s = 8.0

    meta = {
        "dataset": "FER-2013",
        "baseline_emotion": "Neutral",
        "elevated_emotion": "Happy",
        "clips": {},
    }
    meta["clips"]["Transient"] = write_pattern(
        neu,
        hap,
        out / "fer_transient.mp4",
        fps,
        total_s=12.0,
        elevate_spans=[(8.2, 9.2)],
        cal_s=cal_s,
        seed=args.seed + 1,
    )
    meta["clips"]["Transient"]["expect"] = "Transient"

    meta["clips"]["Persistent"] = write_pattern(
        neu,
        hap,
        out / "fer_persistent.mp4",
        fps,
        total_s=14.0,
        elevate_spans=[(8.5, 14.0)],
        cal_s=cal_s,
        seed=args.seed + 2,
    )
    meta["clips"]["Persistent"]["expect"] = "Persistent"

    meta["clips"]["Recurrent"] = write_pattern(
        neu,
        hap,
        out / "fer_recurrent.mp4",
        fps,
        total_s=16.0,
        elevate_spans=[(9.0, 9.9), (12.0, 12.9)],
        cal_s=cal_s,
        seed=args.seed + 3,
    )
    meta["clips"]["Recurrent"]["expect"] = "Recurrent"

    (out / "manifest.json").write_text(json.dumps(meta, indent=2), encoding="utf-8")
    print(f"Wrote FER T/P/R videos under {out.resolve()}")
    print(json.dumps({k: v["path"] for k, v in meta["clips"].items()}, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
