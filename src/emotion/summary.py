"""Categorical emotion layer on top of the baseline-relative analysis.

PTFEA's T/P/R decision is made on deviation from the personal baseline. This module adds
the human-readable side: which emotion the person's baseline was, which emotion each
deviation segment was, and the resulting state sequence, e.g.

    Neutral -> Happy -> Neutral                 (Transient)
    Neutral -> Happy                            (Persistent, never returned)
    Neutral -> Happy -> Neutral -> Happy -> ... (Recurrent)
"""

from __future__ import annotations

from typing import Any

import numpy as np

EMOTIONS = ["Angry", "Disgust", "Fear", "Happy", "Sad", "Surprise", "Neutral"]


def softmax(logits: np.ndarray) -> np.ndarray:
    z = logits - np.nanmax(logits, axis=1, keepdims=True)
    e = np.exp(z)
    return e / np.nansum(e, axis=1, keepdims=True)


def _dominant(probs: np.ndarray, idx: np.ndarray) -> tuple[str | None, float, dict[str, float]]:
    rows = probs[idx]
    rows = rows[np.all(np.isfinite(rows), axis=1)]
    if len(rows) == 0:
        return None, 0.0, {}
    mean = rows.mean(axis=0)
    k = int(np.argmax(mean))
    return EMOTIONS[k], float(mean[k]), {e: round(float(p), 4) for e, p in zip(EMOTIONS, mean)}


def _segment_emotion(probs: np.ndarray, idx: np.ndarray, base_mean: np.ndarray) -> tuple[str | None, float]:
    """Emotion that rose most above the person's own baseline inside the segment.

    Using the baseline-relative rise (not the raw argmax) keeps the label personal: for a
    person whose resting face already looks slightly 'Sad' to the model, a segment is only
    called 'Sad' if sadness actually increased.
    """
    rows = probs[idx]
    rows = rows[np.all(np.isfinite(rows), axis=1)]
    if len(rows) == 0:
        return None, 0.0
    mean = rows.mean(axis=0)
    rise = mean - base_mean
    k = int(np.argmax(rise))
    return EMOTIONS[k], float(mean[k])


def summarize_emotions(
    probs: np.ndarray,
    fps: float,
    baseline_frames: list[int],
    segments: list[dict[str, Any]],
    bin_seconds: float = 1.0,
) -> dict[str, Any]:
    probs = np.asarray(probs, dtype=float)
    T = len(probs)
    base_idx = np.asarray(baseline_frames if baseline_frames else range(min(T, int(fps * 3))), dtype=int)
    base_label, base_conf, base_probs = _dominant(probs, base_idx)
    base_mean = np.array([base_probs.get(e, 0.0) for e in EMOTIONS])

    seg_out = []
    sequence = [base_label] if base_label else []
    for s in segments:
        idx = np.arange(int(s["start_frame"]), int(s["end_frame"]) + 1)
        label, conf = _segment_emotion(probs, idx, base_mean)
        s["emotion"] = label
        s["emotion_confidence"] = round(conf, 4)
        seg_out.append({"start_s": s["start_s"], "end_s": s["end_s"], "emotion": label, "confidence": round(conf, 4)})
        if label:
            sequence.append(label)
            if s.get("returned_to_baseline") and base_label:
                sequence.append(base_label)

    # per-second dominant emotion track (for charts)
    step = max(1, int(round(fps * bin_seconds)))
    track = []
    for start in range(0, T, step):
        label, conf, _ = _dominant(probs, np.arange(start, min(T, start + step)))
        track.append({"t": round(start / fps, 2), "emotion": label, "confidence": round(conf, 4)})

    finite = np.all(np.isfinite(probs), axis=1)
    overall = probs[finite].mean(axis=0) if finite.any() else np.zeros(len(EMOTIONS))

    return {
        "labels": EMOTIONS,
        "baseline_emotion": base_label,
        "baseline_confidence": round(base_conf, 4),
        "baseline_distribution": base_probs,
        "segments": seg_out,
        "sequence": sequence,
        "sequence_text": " → ".join(sequence),
        "overall_distribution": {e: round(float(p), 4) for e, p in zip(EMOTIONS, overall)},
        "track": track,
    }
