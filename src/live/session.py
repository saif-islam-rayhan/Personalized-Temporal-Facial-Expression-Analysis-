"""Streaming PTFEA: feed webcam frames one at a time, get the analysis so far.

Per frame (cheap, done on arrival):
    MediaPipe FaceLandmarker (VIDEO mode) -> square face crop -> FER logits + landmark geometry.
Per analysis call (whole session so far):
    the SAME steps as src.pipeline.run_pipeline after the face stage (landmark gates,
    short-gap interpolation, emotion probabilities) followed by src.pipeline.run_from_features
    (personal baseline, deviation, tau, segments, T/P/R class). Live numbers therefore match
    what the offline pipeline would report on the same frames.
"""

from __future__ import annotations

import time
from pathlib import Path
from typing import Any

import cv2
import numpy as np

ROOT = Path(__file__).resolve().parents[2]
EMOTIONS = ["Angry", "Disgust", "Fear", "Happy", "Sad", "Surprise", "Neutral"]
MAX_SECONDS = 600  # hard cap per session (memory stays small: features only, no frames kept)


def build_config(backend: str, baseline_seconds: float, smooth: str, baseline_mode: str) -> dict[str, Any]:
    """Same config recipe as scripts/analyze_for_api.py (what the web upload path uses)."""
    from src.io_utils import deep_update, load_config, load_config_with_overlay

    base = ROOT / "configs" / "default.yaml"
    cfg = load_config_with_overlay(base, ROOT / "configs" / "fer_embedding.yaml") if backend == "fer" else load_config(base)
    return deep_update(cfg, {
        "baseline": {"mode": baseline_mode, "calibration_seconds": float(baseline_seconds)},
        "deviation": {"smooth": {"method": smooth}},
    })


class LiveSession:
    def __init__(self, backend: str = "fer", baseline_seconds: float = 8.0, smooth: str = "moving_average",
                 baseline_mode: str = "personal"):
        from src.face import FaceTracker
        from src.features.embedding import EmbeddingExtractor

        if backend not in {"fer", "landmarks"}:
            raise ValueError("backend must be fer or landmarks")
        self.backend = backend
        self.baseline_seconds = float(baseline_seconds)
        self.config = build_config(backend, baseline_seconds, smooth, baseline_mode)
        self.tracker = FaceTracker(self.config)
        self.landmarker = self.tracker._ensure_landmarker()
        self.fer = EmbeddingExtractor(self.config, mode="emotion_logits")
        self.fer.fit_or_load()
        self.created = time.time()
        self.ts: list[int] = []
        self.face: list[bool] = []
        self.landmarks: list[np.ndarray | None] = []
        self.logits: list[np.ndarray] = []
        self.geo: list[np.ndarray] = []
        self.last_result: dict[str, Any] | None = None

    # ------------------------------------------------------------------ frames
    @property
    def elapsed(self) -> float:
        return (self.ts[-1] - self.ts[0]) / 1000.0 if len(self.ts) > 1 else 0.0

    def push(self, frame_bgr: np.ndarray, ts_ms: int) -> dict[str, Any]:
        """Process one frame. Returns face box, landmarks (for the overlay) and emotion probs."""
        from mediapipe import Image as MPImage
        from mediapipe import ImageFormat

        from src.features.landmarks import landmarks_to_features

        if self.elapsed >= MAX_SECONDS:
            raise RuntimeError(f"session limit reached ({MAX_SECONDS // 60} minutes)")
        ts_ms = int(ts_ms)
        if self.ts and ts_ms <= self.ts[-1]:
            ts_ms = self.ts[-1] + 1  # MediaPipe VIDEO mode needs strictly increasing timestamps
        rgb = cv2.cvtColor(frame_bgr, cv2.COLOR_BGR2RGB)
        res = self.landmarker.detect_for_video(MPImage(image_format=ImageFormat.SRGB, data=rgb), ts_ms)

        out: dict[str, Any] = {"face": False, "t": round((ts_ms - (self.ts[0] if self.ts else ts_ms)) / 1000.0, 3)}
        logits = np.full(7, np.nan)
        geo = np.full(16, np.nan)
        lm = None
        if res.face_landmarks:
            lm = self.tracker._landmarks_to_array(res.face_landmarks[0])
            crop, (x0, y0, x1, y1) = self.tracker._crop_from_landmarks(frame_bgr, lm)
            logits = self.fer.transform([crop], np.array([True]))[0]
            try:
                geo = landmarks_to_features(np.asarray(lm, float))
            except Exception:
                pass
            h, w = frame_bgr.shape[:2]
            z = logits - logits.max()
            p = np.exp(z) / np.exp(z).sum()
            out.update(
                face=True,
                box=[round(x0 / w, 4), round(y0 / h, 4), round(x1 / w, 4), round(y1 / h, 4)],
                points=np.round(lm[:, :2], 4).reshape(-1).tolist(),
                probs={e: round(float(v), 4) for e, v in zip(EMOTIONS, p)},
            )
        self.ts.append(ts_ms)
        self.face.append(lm is not None)
        self.landmarks.append(lm)
        self.logits.append(logits)
        self.geo.append(geo)
        out["n"] = len(self.ts)
        out["elapsed"] = round(self.elapsed, 2)
        return out

    # ---------------------------------------------------------------- analysis
    def fps(self) -> float:
        n = len(self.ts)
        return (n - 1) / self.elapsed if n > 1 and self.elapsed > 0 else 10.0

    def analyze(self) -> dict[str, Any]:
        """Run the offline analysis on everything received so far."""
        from src.emotion import softmax
        from src.face.quality import apply_landmark_gates
        from src.features.interpolate import interpolate_short_gaps
        from src.pipeline import run_from_features

        n = len(self.ts)
        fps = self.fps()
        face_ratio = float(np.mean(self.face)) if n else 0.0
        info = {"n_frames": n, "elapsed": round(self.elapsed, 2), "fps": round(fps, 2),
                "face_ratio": round(face_ratio, 3), "baseline_seconds": self.baseline_seconds}
        if self.elapsed < self.baseline_seconds + 1.0 or sum(self.face) < 10:
            return {**info, "phase": "calibrating",
                    "progress": round(min(1.0, self.elapsed / max(self.baseline_seconds, 1e-6)), 3)}

        valid = np.array(self.face, dtype=bool)
        valid, gate_warnings = apply_landmark_gates(self.landmarks, valid, self.config)
        if not valid.any():
            return {**info, "phase": "no_face"}
        logits = np.array(self.logits, dtype=float)
        X = logits.copy() if self.backend == "fer" else np.array(self.geo, dtype=float)
        X[~valid] = np.nan
        max_gap = float(self.config.get("face", {}).get("max_missing_interp_seconds", 0.20))
        X, valid = interpolate_short_gaps(X, valid, fps, max_gap)
        if self.backend == "fer":
            probs = softmax(X)
        else:
            lg = logits.copy()
            lg[~np.array(self.face, bool)] = np.nan
            probs = softmax(lg)

        try:
            r = run_from_features(X=X, valid=valid, fps=fps, config=self.config, video_path="live",
                                  clip_id="live", emotion_probs=probs)
        except Exception as e:  # e.g. too few valid calibration frames
            return {**info, "phase": "calibrating", "progress": 1.0, "warning": str(e)}

        d = r.deviation_smooth if r.deviation_smooth is not None else np.zeros(n)
        times = (np.array(self.ts) - self.ts[0]) / 1000.0
        result = r.to_json_dict()
        result.pop("deviation_series", None)
        result.pop("params", None)
        self.last_result = {
            **info,
            "phase": "monitoring",
            "class": r.clip_class,
            "stability": r.stability_tag,
            "tau": round(float(r.tau), 4),
            "baseline": r.baseline,
            "aggregates": r.aggregates,
            "segments": r.segments,
            "emotion": r.emotion,
            "warnings": list(r.warnings) + gate_warnings,
            "series": {
                "t": [round(float(v), 2) for v in times],
                "d": [round(float(v), 4) if np.isfinite(v) else None for v in d],
                "elevated": [bool(v) for v in r.elevated] if r.elevated is not None else [],
            },
        }
        return self.last_result

    def close(self) -> None:
        try:
            self.tracker.close()
        except Exception:
            pass
