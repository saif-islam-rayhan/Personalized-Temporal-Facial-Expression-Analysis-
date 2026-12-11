"""Emotion layer: baseline emotion, segment emotion and the Neutral -> X -> Neutral sequence."""

import numpy as np

from src.emotion import EMOTIONS, softmax, summarize_emotions

H, N, S = EMOTIONS.index("Happy"), EMOTIONS.index("Neutral"), EMOTIONS.index("Sad")


def _probs(labels: list[int], conf: float = 0.8) -> np.ndarray:
    P = np.full((len(labels), 7), (1 - conf) / 6)
    P[np.arange(len(labels)), labels] = conf
    return P


def _seg(a, b, ret):
    return {"start_frame": a, "end_frame": b, "start_s": a / 10, "end_s": b / 10, "returned_to_baseline": ret}


def test_transient_sequence():
    P = _probs([N] * 80 + [H] * 10 + [N] * 30)
    segs = [_seg(80, 89, True)]
    out = summarize_emotions(P, 10.0, list(range(80)), segs)
    assert out["baseline_emotion"] == "Neutral"
    assert out["sequence"] == ["Neutral", "Happy", "Neutral"]
    assert segs[0]["emotion"] == "Happy"


def test_recurrent_and_persistent_sequences():
    P = _probs([N] * 80 + [H] * 10 + [N] * 10 + [H] * 10 + [N] * 10)
    out = summarize_emotions(P, 10.0, list(range(80)), [_seg(80, 89, True), _seg(100, 109, True)])
    assert out["sequence_text"] == "Neutral → Happy → Neutral → Happy → Neutral"

    P = _probs([N] * 80 + [H] * 40)
    out = summarize_emotions(P, 10.0, list(range(80)), [_seg(80, 119, False)])
    assert out["sequence"] == ["Neutral", "Happy"]


def test_segment_emotion_is_relative_to_personal_baseline():
    # This person's resting face already looks 'Sad' to the model; a rise in Happy must
    # be reported as Happy even though Sad is still the larger raw probability.
    base = np.tile(np.eye(7)[S] * 0.6 + np.eye(7)[N] * 0.3 + 0.1 / 7, (50, 1))
    seg = np.tile(np.eye(7)[S] * 0.5 + np.eye(7)[H] * 0.4 + 0.1 / 7, (10, 1))
    out = summarize_emotions(np.vstack([base, seg]), 10.0, list(range(50)), [_seg(50, 59, False)])
    assert out["baseline_emotion"] == "Sad"
    assert out["segments"][0]["emotion"] == "Happy"


def test_softmax_rows_sum_to_one():
    p = softmax(np.random.default_rng(0).normal(size=(5, 7)))
    assert np.allclose(p.sum(axis=1), 1.0)
