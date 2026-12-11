#!/usr/bin/env python3
"""Generate synthetic feature clips with T/P/R labels for ML + evaluation."""

from __future__ import annotations

import json
from pathlib import Path

import numpy as np
import yaml

from src.pipeline import run_from_features


def make_clip(kind: str, fps: float = 10.0, seed: int = 0) -> tuple[np.ndarray, np.ndarray, float, str]:
    rng = np.random.default_rng(seed)
    if kind == "Transient":
        total_s, elev = 12.0, [(8.2, 9.0)]
    elif kind == "Persistent":
        total_s, elev = 14.0, [(8.5, 14.0)]
    elif kind == "Recurrent":
        total_s, elev = 16.0, [(9.0, 9.8), (12.0, 12.9)]
    elif kind == "BaselineStable":
        total_s, elev = 10.0, []
    else:
        raise ValueError(kind)

    t = int(round(total_s * fps))
    X = rng.normal(0, 0.01, size=(t, 4))
    for a, b in elev:
        X[int(round(a * fps)) : int(round(b * fps))] += 3.0
    valid = np.ones(t, dtype=bool)
    return X, valid, fps, kind


def main() -> None:
    root = Path("data/processed/synthetic_clips")
    root.mkdir(parents=True, exist_ok=True)
    with open("configs/default.yaml") as f:
        cfg = yaml.safe_load(f)

    index = []
    for kind in ["Transient", "Persistent", "Recurrent", "BaselineStable"]:
        for i in range(30):
            X, valid, fps, label = make_clip(kind, seed=1000 + i + hash(kind) % 1000)
            # slight timing jitter
            if kind != "BaselineStable" and i % 3 == 0:
                X = np.roll(X, shift=i % 5, axis=0)
            out = root / f"{kind.lower()}_{i:02d}.npz"
            np.savez_compressed(out, X=X, valid=valid.astype(np.uint8), fps=fps, label=label)
            # sanity with rules
            r = run_from_features(X, valid, fps, cfg, clip_id=out.stem)
            index.append(
                {
                    "path": str(out),
                    "label": label,
                    "rules_pred": r.clip_class,
                    "match_rules": int(r.clip_class == label),
                }
            )

    (root / "index.json").write_text(json.dumps(index, indent=2), encoding="utf-8")
    n_ok = sum(x["match_rules"] for x in index)
    print(f"Wrote {len(index)} clips; rules match {n_ok}/{len(index)}")


if __name__ == "__main__":
    main()
