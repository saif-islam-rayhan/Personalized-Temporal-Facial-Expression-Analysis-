"""Phase 5: MediaPipe face detection + landmark features on sample portrait."""

from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np
import pytest
import yaml

from src.face import FaceTracker
from src.features.landmarks import LandmarkGeometryExtractor, landmarks_to_features

ROOT = Path(__file__).resolve().parents[1]
PORTRAIT = ROOT / "data" / "raw" / "smoke" / "portrait.jpg"
MODEL = ROOT / "models" / "face_landmarker.task"


@pytest.mark.skipif(not PORTRAIT.is_file(), reason="portrait.jpg missing")
@pytest.mark.skipif(not MODEL.is_file(), reason="face_landmarker.task missing")
def test_face_tracker_detects_portrait_frames():
    img = cv2.imread(str(PORTRAIT))
    assert img is not None
    if max(img.shape[:2]) > 640:
        s = 640 / max(img.shape[:2])
        img = cv2.resize(img, (int(img.shape[1] * s), int(img.shape[0] * s)))
    frames = [img for _ in range(5)]
    with (ROOT / "configs" / "default.yaml").open() as f:
        cfg = yaml.safe_load(f)
    cfg = dict(cfg)
    cfg["_runtime_fps"] = 10.0
    cfg["face"]["landmarker_model"] = str(MODEL)
    tracker = FaceTracker(cfg)
    try:
        result = tracker.process(frames)
    finally:
        tracker.close()
    assert result.valid.all()
    assert result.landmarks[0] is not None
    assert result.landmarks[0].shape[1] == 2
    assert result.crops[0] is not None
    assert result.crops[0].shape[0] == cfg["face"]["crop_size"]


@pytest.mark.skipif(not PORTRAIT.is_file(), reason="portrait.jpg missing")
@pytest.mark.skipif(not MODEL.is_file(), reason="face_landmarker.task missing")
def test_landmark_features_finite():
    img = cv2.imread(str(PORTRAIT))
    frames = [img]
    with (ROOT / "configs" / "default.yaml").open() as f:
        cfg = yaml.safe_load(f)
    cfg = dict(cfg)
    cfg["_runtime_fps"] = 10.0
    cfg["face"]["landmarker_model"] = str(MODEL)
    tracker = FaceTracker(cfg)
    try:
        result = tracker.process(frames)
    finally:
        tracker.close()
    feats = landmarks_to_features(result.landmarks[0])
    assert feats.shape == (16,)
    assert np.all(np.isfinite(feats))
    X = LandmarkGeometryExtractor(cfg).transform_landmarks(result.landmarks, result.valid)
    assert X.shape == (1, 16)
    assert np.all(np.isfinite(X[0]))
