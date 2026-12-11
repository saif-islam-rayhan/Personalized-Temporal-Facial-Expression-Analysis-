"""Shared dataclasses for PTFEA pipeline contracts (Phase 4)."""

from __future__ import annotations

from dataclasses import dataclass, field, asdict
from typing import Any

import numpy as np


@dataclass
class FaceTrackResult:
    """Per-frame face crops, validity, and optional landmarks."""

    crops: list[np.ndarray | None]
    valid: np.ndarray  # (T,) bool
    bboxes: list[tuple[int, int, int, int] | None] = field(default_factory=list)
    confidences: np.ndarray | None = None
    # Each entry is (N, 2) normalized landmark xy in [0, 1], or None if missing.
    landmarks: list[np.ndarray | None] = field(default_factory=list)


@dataclass
class BaselineModel:
    mu: np.ndarray
    sigma: np.ndarray
    frame_indices: list[int]
    start_s: float
    end_s: float
    warnings: list[str] = field(default_factory=list)

    def summary(self) -> dict[str, Any]:
        return {
            "start_s": self.start_s,
            "end_s": self.end_s,
            "n_frames": len(self.frame_indices),
            "mu_norm": float(np.linalg.norm(self.mu)),
            "mean_sigma": float(np.mean(self.sigma)),
            "warnings": list(self.warnings),
        }


@dataclass
class DeviationSeries:
    d: np.ndarray
    d_smooth: np.ndarray
    tau: float
    elevated: np.ndarray  # bool


@dataclass
class Segment:
    start_frame: int
    end_frame: int
    start_s: float
    end_s: float
    duration_s: float
    peak: float
    mean: float
    stability_std: float
    returned_to_baseline: bool

    def to_dict(self) -> dict[str, Any]:
        return asdict(self)


@dataclass
class AnalysisResult:
    video_path: str
    fps: float
    n_frames: int
    clip_class: str
    tau: float
    baseline: dict[str, Any]
    segments: list[dict[str, Any]]
    aggregates: dict[str, Any]
    params: dict[str, Any]
    warnings: list[str] = field(default_factory=list)
    subject_id: str | None = None
    clip_id: str | None = None
    stability_tag: str | None = None
    baseline_mode: str | None = None
    # Full series kept optional for plotting; not always serialized.
    deviation_smooth: np.ndarray | None = None
    elevated: np.ndarray | None = None
    # Categorical emotion layer (baseline emotion, per-segment emotion, state sequence).
    emotion: dict[str, Any] | None = None

    def to_json_dict(self) -> dict[str, Any]:
        return {
            "schema_version": "1.1",
            "clip_id": self.clip_id,
            "subject_id": self.subject_id,
            "video_path": self.video_path,
            "fps": self.fps,
            "n_frames": self.n_frames,
            "class": self.clip_class,
            "stability_tag": self.stability_tag,
            "baseline_mode": self.baseline_mode,
            "calibration": {
                **self.baseline,
                "tau": self.tau,
            },
            "segments": self.segments,
            "aggregates": self.aggregates,
            "params": self.params,
            "warnings": self.warnings,
            "emotion": self.emotion,
            "deviation_series": (
                [round(float(v), 4) if np.isfinite(v) else None for v in self.deviation_smooth]
                if self.deviation_smooth is not None
                else None
            ),
        }
