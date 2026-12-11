"""Position-invariant clip features from per-frame baseline-relative signals.

Used by the learned T/P/R head for real talking-face video
(scripts/train_real_tpr_classifier.py). Every signal is computed relative to the
person's own calibration window, so the head still answers the PTFEA question
("how did this face change relative to its own normal?").

Signals:
  dev_fer   z-score L2 deviation of FER logits from personal baseline
  dev_lmk   z-score L2 deviation of landmark geometry from personal baseline
  emo       rise of the dominant shifted emotion's probability above baseline
            (speech moves the face but does not raise P(Angry); separates a
            second emotional burst from talking)
"""

from __future__ import annotations

import numpy as np

from src.segment import build_segments
from src.types import DeviationSeries

SCALES_S = (0.0, 0.6, 1.0)      # extra smoothing (seconds)
THRESH_K = (1.0, 2.0)           # tau = mean_baseline + k * std_baseline
MERGE_GAPS_S = (0.3, 1.0)


def _fill(x: np.ndarray) -> np.ndarray:
    x = np.asarray(x, float)
    ok = np.isfinite(x)
    if not ok.any():
        return np.zeros_like(x)
    idx = np.arange(len(x))
    return np.interp(idx, idx[ok], x[ok])


def _smooth(x: np.ndarray, w: int) -> np.ndarray:
    if w <= 1:
        return x
    p = np.pad(x, (w // 2, w - 1 - w // 2), mode="edge")
    return np.convolve(p, np.ones(w) / w, mode="valid")


def zscore_dev(X: np.ndarray, valid: np.ndarray, cal: int) -> np.ndarray:
    Xb = X[:cal][valid[:cal]]
    mu, sd = Xb.mean(0), Xb.std(0) + 1e-6
    d = np.sqrt((((X - mu) / sd) ** 2).mean(1))
    d[~valid] = np.nan
    return _fill(d)


def emotion_rise(logits: np.ndarray, valid: np.ndarray, cal: int, neutral_idx: int = 6) -> np.ndarray:
    z = logits - logits.max(1, keepdims=True)
    p = np.exp(z) / np.exp(z).sum(1, keepdims=True)
    base = p[:cal][valid[:cal]].mean(0)
    rise = p - base
    post = rise[cal:][valid[cal:]]
    cand = [i for i in range(p.shape[1]) if i != neutral_idx]
    dom = cand[int(np.argmax(post[:, cand].mean(0)))] if len(post) else cand[0]
    s = rise[:, dom] - 0.5 * rise[:, neutral_idx]
    s[~valid] = np.nan
    return _fill(s)


def episode_features(sig: np.ndarray, cal: int, fps: float) -> list[float]:
    f: list[float] = []
    Tp = max(1, len(sig) - cal) / fps
    n15 = max(1, int(1.5 * fps))
    for sc in SCALES_S:
        s = _smooth(sig, max(1, int(round(sc * fps))))
        b = s[:cal]
        m, sd = float(b.mean()), float(b.std()) + 1e-6
        z = (s[cal:] - m) / sd
        f += [z.mean(), z.max(), np.percentile(z, 25), np.percentile(z, 75), z.std(), z[-n15:].mean(), z[:n15].mean()]
        for k in THRESH_K:
            tau = m + k * sd
            el = s > tau
            el[:cal] = False
            for gap in MERGE_GAPS_S:
                cfg = {"segmentation": {"min_duration_seconds": 0.6, "merge_gap_seconds": gap,
                                        "return": {"lookahead_seconds": 2.0, "sustain_seconds": 0.8}}}
                segs = build_segments(DeviationSeries(d=s, d_smooth=s, tau=tau, elevated=el), fps, cfg)
                du = [x.duration_s for x in segs] or [0.0]
                f += [len(segs), max(du) / Tp, sum(du) / Tp, sum(x.returned_to_baseline for x in segs),
                      float(el[-1]), float(el[cal:].mean()),
                      (segs[0].start_s - cal / fps) / Tp if segs else 1.0,
                      (segs[-1].end_s - cal / fps) / Tp if segs else 0.0]
    return f


def clip_features(fer: np.ndarray, valid_fer: np.ndarray, lmk: np.ndarray | None, valid_lmk: np.ndarray | None,
                  fps: float, cal: int) -> np.ndarray:
    sigs = [zscore_dev(fer, valid_fer, cal), emotion_rise(fer, valid_fer, cal)]
    if lmk is not None:
        sigs.append(zscore_dev(lmk, valid_lmk, cal))
    out: list[float] = []
    for s in sigs:
        out += episode_features(s, cal, fps)
    return np.nan_to_num(np.asarray(out, float))
