"""Elevated-segment construction and temporal features."""

from __future__ import annotations

from typing import Any

import numpy as np

from src.types import DeviationSeries, Segment


def _contiguous_runs(elevated: np.ndarray) -> list[tuple[int, int]]:
    runs: list[tuple[int, int]] = []
    t = 0
    n = len(elevated)
    while t < n:
        if not elevated[t]:
            t += 1
            continue
        a = t
        while t < n and elevated[t]:
            t += 1
        b = t - 1
        runs.append((a, b))
    return runs


def _merge_gaps(
    segs: list[tuple[int, int]], gap_max_frames: int
) -> list[tuple[int, int]]:
    if not segs:
        return []
    merged = [segs[0]]
    for a, b in segs[1:]:
        pa, pb = merged[-1]
        gap = a - pb - 1
        if gap <= gap_max_frames:
            merged[-1] = (pa, b)
        else:
            merged.append((a, b))
    return merged


def check_return(
    d_smooth: np.ndarray,
    end_frame: int,
    tau: float,
    fps: float,
    return_cfg: dict[str, Any],
) -> bool:
    lookahead_s = float(return_cfg.get("lookahead_seconds", 2.0))
    sustain_s = float(return_cfg.get("sustain_seconds", 0.30))
    look_n = int(round(lookahead_s * fps))
    need = max(1, int(round(sustain_s * fps)))
    start = end_frame + 1
    end = min(len(d_smooth), start + look_n)
    if start >= len(d_smooth):
        return False
    streak = 0
    for t in range(start, end):
        val = d_smooth[t]
        if np.isfinite(val) and val <= tau:
            streak += 1
            if streak >= need:
                return True
        else:
            streak = 0
    return False


def build_segments(
    deviation: DeviationSeries,
    fps: float,
    config: dict[str, Any],
) -> list[Segment]:
    seg_cfg = config.get("segmentation", {})
    min_dur = float(seg_cfg.get("min_duration_seconds", 0.40))
    merge_gap_s = float(seg_cfg.get("merge_gap_seconds", 0.30))
    min_frames = max(1, int(round(min_dur * fps)))
    gap_frames = max(0, int(round(merge_gap_s * fps)))

    raw = _contiguous_runs(deviation.elevated)
    kept = [(a, b) for a, b in raw if (b - a + 1) >= min_frames]
    kept = _merge_gaps(kept, gap_frames)

    # Re-filter after merge
    kept = [(a, b) for a, b in kept if (b - a + 1) >= min_frames]

    return_cfg = seg_cfg.get("return", {})
    segments: list[Segment] = []
    d = deviation.d_smooth
    for a, b in kept:
        sl = d[a : b + 1]
        finite = sl[np.isfinite(sl)]
        if finite.size == 0:
            continue
        peak = float(np.max(finite))
        mean = float(np.mean(finite))
        stab = float(np.std(finite, ddof=1 if finite.size > 1 else 0))
        ret = check_return(d, b, deviation.tau, fps, return_cfg)
        segments.append(
            Segment(
                start_frame=a,
                end_frame=b,
                start_s=a / fps,
                end_s=(b + 1) / fps,
                duration_s=(b - a + 1) / fps,
                peak=peak,
                mean=mean,
                stability_std=stab,
                returned_to_baseline=ret,
            )
        )
    return segments
