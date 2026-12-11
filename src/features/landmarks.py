"""Landmark geometric features from MediaPipe Face Mesh indices."""

from __future__ import annotations

from typing import Any

import numpy as np

# MediaPipe Face Landmarker canonical indices
IDX = {
    "left_eye_outer": 33,
    "right_eye_outer": 263,
    "left_eye_upper": 159,
    "left_eye_lower": 145,
    "right_eye_upper": 386,
    "right_eye_lower": 374,
    "nose_tip": 1,
    "mouth_left": 61,
    "mouth_right": 291,
    "upper_lip": 13,
    "lower_lip": 14,
    "left_brow": 105,
    "right_brow": 334,
    "chin": 152,
    "forehead": 10,
}


def _dist(a: np.ndarray, b: np.ndarray) -> float:
    return float(np.linalg.norm(a - b))


def landmarks_to_features(pts: np.ndarray) -> np.ndarray:
    """Convert (N,2) normalized landmarks → compact geometry vector."""
    def p(name: str) -> np.ndarray:
        return pts[IDX[name], :2]

    iod = _dist(p("left_eye_outer"), p("right_eye_outer"))
    iod = max(iod, 1e-6)

    mouth_w = _dist(p("mouth_left"), p("mouth_right")) / iod
    mouth_h = _dist(p("upper_lip"), p("lower_lip")) / iod
    eye_l = _dist(p("left_eye_upper"), p("left_eye_lower")) / iod
    eye_r = _dist(p("right_eye_upper"), p("right_eye_lower")) / iod
    brow_l = _dist(p("left_brow"), p("left_eye_upper")) / iod
    brow_r = _dist(p("right_brow"), p("right_eye_upper")) / iod
    nose_mouth = _dist(p("nose_tip"), (p("upper_lip") + p("lower_lip")) / 2.0) / iod
    face_h = _dist(p("forehead"), p("chin")) / iod

    # Mouth center relative to eye midpoint (smile / shift cues)
    eye_mid = (p("left_eye_outer") + p("right_eye_outer")) / 2.0
    mouth_mid = (p("mouth_left") + p("mouth_right")) / 2.0
    mouth_dx = float((mouth_mid[0] - eye_mid[0]) / iod)
    mouth_dy = float((mouth_mid[1] - eye_mid[1]) / iod)

    # Corner lift relative to mouth midpoint (crude smile proxy)
    left_lift = float((p("mouth_left")[1] - mouth_mid[1]) / iod)
    right_lift = float((p("mouth_right")[1] - mouth_mid[1]) / iod)

    return np.array(
        [
            mouth_w,
            mouth_h,
            eye_l,
            eye_r,
            brow_l,
            brow_r,
            nose_mouth,
            face_h,
            mouth_dx,
            mouth_dy,
            left_lift,
            right_lift,
            abs(left_lift - right_lift),
            eye_l - eye_r,
            brow_l - brow_r,
            mouth_w * mouth_h,  # mouth aperture proxy
        ],
        dtype=np.float64,
    )


class LandmarkGeometryExtractor:
    """Compact distances/ratios from facial landmarks → (T, D)."""

    def __init__(self, config: dict[str, Any]):
        self.config = config
        self.feature_dim = 16

    def fit_or_load(self) -> None:
        return None

    def transform_landmarks(
        self, landmarks: list[np.ndarray | None], valid: np.ndarray
    ) -> np.ndarray:
        t = len(landmarks)
        X = np.full((t, self.feature_dim), np.nan, dtype=float)
        valid = np.asarray(valid, dtype=bool)
        for i in range(t):
            if not valid[i] or landmarks[i] is None:
                continue
            pts = np.asarray(landmarks[i], dtype=float)
            if pts.ndim != 2 or pts.shape[0] < max(IDX.values()) + 1:
                continue
            X[i] = landmarks_to_features(pts)
        return X

    def transform(
        self, crops: list[np.ndarray | None], valid: np.ndarray
    ) -> np.ndarray:
        raise NotImplementedError(
            "LandmarkGeometryExtractor needs FaceTrackResult.landmarks via "
            "transform_landmarks(...). Use the video pipeline path."
        )
