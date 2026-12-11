#!/usr/bin/env python3
"""Extract labeled face crops from CREMA-D takes for FER domain adaptation.

Uses the same MediaPipe crop as the pipeline (src/face/tracker.py), so training crops
look exactly like what the FER model sees at inference time.

Only actors OUTSIDE the real-face benchmark (1001-1012) should be used for training:
the default range is 1013-1091, so evaluation actors never leak into the model.

Output: data/processed/cremad_crops/a<actor>.npz with
  X     (n, 128, 128, 3) uint8 BGR crops
  y     (n,) FER-2013 label index (Angry, Disgust, Fear, Happy, Sad, Surprise, Neutral)
  take  (n,) take name (actor_sentence_emotion)

Usage:
  PYTHONPATH=. python scripts/extract_cremad_crops.py --first 1013 --last 1091
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from src.resources import recycled_map, safe_workers  # noqa: E402

FER_INDEX = {"ANG": 0, "DIS": 1, "FEA": 2, "HAP": 3, "SAD": 4, "NEU": 6}
SIZE = 128
STEP_SECONDS = 1 / 6   # sample ~6 frames per second
ONSET = 0.35           # emotional takes: skip the first frames (mouth still closed / neutral)
TAIL = 0.15


def one(job: tuple[str, str, str]) -> str:
    actor, src, out = job
    import cv2

    from src.face import FaceTracker
    from src.io_utils import load_config, load_video

    dst = Path(out) / f"a{actor}.npz"
    if dst.is_file():
        return f"skip {dst.name}"
    cfg = load_config(ROOT / "configs/default.yaml")
    xs, ys, takes = [], [], []
    for f in sorted(Path(src).glob(f"{actor}_*_*_*.flv")):
        emo = f.stem.split("_")[2]
        if emo not in FER_INDEX:
            continue
        try:
            frames, fps = load_video(f)
        except Exception:
            continue
        step = max(1, int(round(fps * STEP_SECONDS)))
        lo = int(round(fps * ONSET)) if emo != "NEU" else 0
        hi = len(frames) - int(round(fps * TAIL))
        picked = frames[lo:hi:step]
        if not picked:
            continue
        # fresh tracker per take: MediaPipe VIDEO mode needs increasing timestamps
        tracker = FaceTracker(cfg)
        try:
            res = tracker.process(picked)
        finally:
            tracker.close()
        for crop, ok in zip(res.crops, res.valid):
            if not ok or crop is None:
                continue
            xs.append(cv2.resize(crop, (SIZE, SIZE), interpolation=cv2.INTER_AREA))
            ys.append(FER_INDEX[emo])
            takes.append(f.stem.rsplit("_", 1)[0])
    if not xs:
        return f"empty a{actor}"
    np.savez(dst, X=np.stack(xs), y=np.array(ys, np.int64), take=np.array(takes))
    return f"ok a{actor} n={len(xs)}"


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--src", default=str(ROOT / "data/raw/cremad/flv"))
    ap.add_argument("--out", default=str(ROOT / "data/processed/cremad_crops"))
    ap.add_argument("--first", type=int, default=1013)
    ap.add_argument("--last", type=int, default=1091)
    ap.add_argument("--workers", type=int, default=0, help="0 = auto from free RAM")
    args = ap.parse_args()
    if args.first <= 1012:
        print("warning: actors 1001-1012 are the evaluation set; do not train on them", flush=True)
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    jobs = [(str(a), args.src, str(out)) for a in range(args.first, args.last + 1)]
    workers = safe_workers(args.workers, per_worker_gb=1.0)
    print(f"actors={len(jobs)} workers={workers}", flush=True)
    for msg in recycled_map(one, jobs, workers):
        print(msg, flush=True)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
