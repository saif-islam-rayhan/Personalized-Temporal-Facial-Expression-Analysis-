#!/usr/bin/env python3
"""Cache per-frame features for the real-face T/P/R clips (one face-pipeline pass per clip).

For each clip in the manifest writes experiments/real_cache/<clip_id>.npz with
  fer      (T, 7)  fine-tuned ResNet18 FER-2013 logits
  lmk      (T, D)  landmark geometry features
  valid_*  (T,)    frame validity per backend
  fps, cal_frames  calibration window length in frames

Used by scripts/train_real_tpr_classifier.py (learned T/P/R head, actor-held-out).

Usage:
  PYTHONPATH=. python scripts/cache_real_features.py    # workers auto-sized from free RAM
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from src.resources import recycled_map, safe_workers  # noqa: E402


def capture(video: str, cfg: dict) -> tuple[np.ndarray, np.ndarray, float]:
    """Run the face + feature stages and grab X / valid right before baseline fitting."""
    import src.pipeline as P

    box: dict = {}
    real = P.run_from_features

    def grab(X, valid, fps, config, **kw):
        box.update(X=np.asarray(X, float), valid=np.asarray(valid, bool), fps=float(fps))
        raise StopIteration

    P.run_from_features = grab
    try:
        P.run_pipeline(video, cfg)
    except StopIteration:
        pass
    finally:
        P.run_from_features = real
    return box["X"], box["valid"], box["fps"]


def one(job: tuple) -> str:
    c, out, ckpt, reuse = job
    import torch

    torch.set_num_threads(2)
    from src.io_utils import load_config, load_config_with_overlay

    dst = Path(out) / f"a{c['actor']}_{Path(c['path']).stem}.npz"
    if dst.is_file():
        return f"skip {dst.name}"
    base = ROOT / "configs/default.yaml"
    fcfg = load_config_with_overlay(base, ROOT / "configs/fer_embedding.yaml")
    if ckpt:
        fcfg.setdefault("features", {})["fer_checkpoint"] = ckpt
    fer, vf, fps = capture(str(ROOT / c["path"]), fcfg)
    old = Path(reuse) / dst.name if reuse else None
    if old is not None and old.is_file():
        # landmark features do not depend on the FER model: reuse them
        d = np.load(old)
        lmk, vl = d["lmk"], d["valid_lmk"]
    else:
        lmk, vl, _ = capture(str(ROOT / c["path"]), load_config(base))
    np.savez_compressed(dst, fer=fer, valid_fer=vf, lmk=lmk, valid_lmk=vl, fps=fps,
                        cal_frames=int(round(float(c["calibration_seconds"]) * fps)))
    return f"ok {dst.name} T={len(fer)}"


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--manifest", default=str(ROOT / "data/raw/cremad_tpr/manifest.json"))
    ap.add_argument("--out", default=str(ROOT / "experiments/real_cache"))
    ap.add_argument("--workers", type=int, default=0, help="0 = auto from free RAM")
    ap.add_argument("--fer-checkpoint", default=None, help="FER model to use instead of the default")
    ap.add_argument("--reuse-lmk-from", default=None, help="copy landmark features from an older cache dir")
    args = ap.parse_args()
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    clips = json.loads(Path(args.manifest).read_text())["clips"]
    workers = safe_workers(args.workers)
    print(f"workers={workers}", flush=True)
    for msg in recycled_map(one, [(c, str(out), args.fer_checkpoint, args.reuse_lmk_from) for c in clips], workers):
        print(msg, flush=True)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
