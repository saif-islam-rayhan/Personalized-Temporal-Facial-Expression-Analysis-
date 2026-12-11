"""MediaPipe Tasks FaceLandmarker-based single-face tracker."""

from __future__ import annotations

from pathlib import Path
from typing import Any

import cv2
import numpy as np

from src.types import FaceTrackResult

_DEFAULT_MODEL = Path(__file__).resolve().parents[2] / "models" / "face_landmarker.task"


class FaceTracker:
    """Detect one face per frame, return square crops + normalized landmarks."""

    def __init__(self, config: dict[str, Any]):
        self.config = config
        face_cfg = config.get("face", {})
        self.min_conf = float(face_cfg.get("min_detection_confidence", 0.5))
        self.crop_size = int(face_cfg.get("crop_size", 256))
        self.bbox_margin = float(face_cfg.get("bbox_margin", 0.25))
        model_path = face_cfg.get("landmarker_model") or str(_DEFAULT_MODEL)
        self.model_path = Path(model_path)
        if not self.model_path.is_file():
            # Resolve relative paths against repo root (…/ptfea)
            repo_root = Path(__file__).resolve().parents[2]
            candidate = repo_root / model_path
            if candidate.is_file():
                self.model_path = candidate
        if not self.model_path.is_file():
            raise FileNotFoundError(
                f"Face landmarker model not found: {self.model_path}. "
                "Download face_landmarker.task into models/."
            )
        self._landmarker = None

    def _ensure_landmarker(self):
        if self._landmarker is not None:
            return self._landmarker
        from mediapipe.tasks import python as mp_python
        from mediapipe.tasks.python import vision

        base = mp_python.BaseOptions(model_asset_path=str(self.model_path))
        options = vision.FaceLandmarkerOptions(
            base_options=base,
            running_mode=vision.RunningMode.VIDEO,
            num_faces=1,
            min_face_detection_confidence=self.min_conf,
            min_face_presence_confidence=self.min_conf,
            min_tracking_confidence=self.min_conf,
            output_face_blendshapes=False,
            output_facial_transformation_matrixes=False,
        )
        self._landmarker = vision.FaceLandmarker.create_from_options(options)
        return self._landmarker

    def close(self) -> None:
        if self._landmarker is not None:
            self._landmarker.close()
            self._landmarker = None

    def __del__(self):
        try:
            self.close()
        except Exception:
            pass

    @staticmethod
    def _landmarks_to_array(face_landmarks) -> np.ndarray:
        pts = np.array([[lm.x, lm.y] for lm in face_landmarks], dtype=np.float32)
        return pts

    def _crop_from_landmarks(
        self, frame_bgr: np.ndarray, landmarks_norm: np.ndarray
    ) -> tuple[np.ndarray, tuple[int, int, int, int]]:
        h, w = frame_bgr.shape[:2]
        xs = landmarks_norm[:, 0] * w
        ys = landmarks_norm[:, 1] * h
        x0, x1 = float(xs.min()), float(xs.max())
        y0, y1 = float(ys.min()), float(ys.max())
        bw, bh = x1 - x0, y1 - y0
        cx, cy = (x0 + x1) / 2.0, (y0 + y1) / 2.0
        side = max(bw, bh) * (1.0 + self.bbox_margin)
        side = max(side, 1.0)
        x_a = int(round(cx - side / 2))
        y_a = int(round(cy - side / 2))
        x_b = int(round(cx + side / 2))
        y_b = int(round(cy + side / 2))
        # clip
        x_a = max(0, x_a)
        y_a = max(0, y_a)
        x_b = min(w, x_b)
        y_b = min(h, y_b)
        crop = frame_bgr[y_a:y_b, x_a:x_b]
        if crop.size == 0:
            crop = frame_bgr
            x_a, y_a, x_b, y_b = 0, 0, w, h
        crop = cv2.resize(crop, (self.crop_size, self.crop_size), interpolation=cv2.INTER_LINEAR)
        return crop, (x_a, y_a, x_b, y_b)

    def process(self, frames: list[np.ndarray]) -> FaceTrackResult:
        from mediapipe import Image as MPImage
        from mediapipe import ImageFormat

        landmarker = self._ensure_landmarker()
        t_count = len(frames)
        crops: list[np.ndarray | None] = []
        valid = np.zeros(t_count, dtype=bool)
        bboxes: list[tuple[int, int, int, int] | None] = []
        landmarks: list[np.ndarray | None] = []
        confidences = np.full(t_count, np.nan, dtype=float)

        for i, frame in enumerate(frames):
            rgb = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
            mp_image = MPImage(image_format=ImageFormat.SRGB, data=rgb)
            fps = float(self.config.get("_runtime_fps", 30.0))
            ts_ms = int(round(i * 1000.0 / max(fps, 1e-3)))
            result = landmarker.detect_for_video(mp_image, ts_ms)

            if not result.face_landmarks:
                crops.append(None)
                bboxes.append(None)
                landmarks.append(None)
                continue

            lm = self._landmarks_to_array(result.face_landmarks[0])
            crop, bbox = self._crop_from_landmarks(frame, lm)
            crops.append(crop)
            bboxes.append(bbox)
            landmarks.append(lm)
            valid[i] = True
            confidences[i] = 1.0

        return FaceTrackResult(
            crops=crops,
            valid=valid,
            bboxes=bboxes,
            confidences=confidences,
            landmarks=landmarks,
        )
