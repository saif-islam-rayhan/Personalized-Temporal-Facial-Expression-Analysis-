"""End-to-end PTFEA orchestration."""

from __future__ import annotations

from pathlib import Path
from typing import Any

import numpy as np

from src.baseline import fit_baseline
from src.classify import classify_tpr
from src.classify.stability import stability_tag
from src.deviation import compute_deviation
from src.io_utils import ensure_dir, load_video
from src.segment import build_segments
from src.types import AnalysisResult, FaceTrackResult
from src.visualize import plot_timeline, write_result_json, write_segments_csv


def _aggregates(segments, elevated: np.ndarray) -> dict[str, Any]:
    if not segments:
        return {
            "K": 0,
            "D_max": 0.0,
            "D_sum": 0.0,
            "M_peak": 0.0,
            "N_return": 0,
            "end_elevated": bool(elevated[-1]) if len(elevated) else False,
        }
    return {
        "K": len(segments),
        "D_max": max(s.duration_s for s in segments),
        "D_sum": sum(s.duration_s for s in segments),
        "M_peak": max(s.peak for s in segments),
        "N_return": sum(1 for s in segments if s.returned_to_baseline),
        "end_elevated": bool(elevated[-1]),
    }


def _emotion_probs(ftype, X, crops, valid, config) -> np.ndarray | None:
    """Per-frame FER-2013 emotion probabilities (T, 7), or None if unavailable."""
    from src.emotion import softmax

    if ftype == "emotion_logits":
        return softmax(X)
    try:
        from src.features.embedding import EmbeddingExtractor

        fer = EmbeddingExtractor(config, mode="emotion_logits")
        if not fer.ckpt.is_file():
            return None
        return softmax(fer.transform(crops, valid))
    except Exception:  # emotion layer is optional for the landmark backend
        return None


def run_from_features(
    X: np.ndarray,
    valid: np.ndarray,
    fps: float,
    config: dict[str, Any],
    video_path: str = "synthetic",
    baseline_override: tuple[float, float] | None = None,
    output_dir: str | Path | None = None,
    subject_id: str | None = None,
    clip_id: str | None = None,
    emotion_probs: np.ndarray | None = None,
) -> AnalysisResult:
    """Core analysis path used by tests and by full video pipeline once features exist."""
    baseline = fit_baseline(X, valid, fps, config, override_interval=baseline_override)
    deviation = compute_deviation(X, valid, baseline, config, fps)
    if (
        config.get("segmentation", {}).get("exclude_calibration", True)
        and str(config.get("baseline", {}).get("mode", "personal")) == "personal"
        and baseline.frame_indices
    ):
        # The calibration window defines this person's normal face; changes are only
        # searched for after it (otherwise talking / blinking during calibration would be
        # reported as an expression shift relative to itself).
        deviation.elevated = deviation.elevated.copy()
        deviation.elevated[: max(baseline.frame_indices) + 1] = False
    segments = build_segments(deviation, fps, config)
    end_elevated = bool(deviation.elevated[-1]) if len(deviation.elevated) else False
    clip_class = classify_tpr(segments, end_elevated, config)
    stab = stability_tag(segments, config)

    warnings = list(baseline.warnings)
    seg_dicts = [s.to_dict() for s in segments]
    emotion = None
    if emotion_probs is not None:
        from src.emotion import summarize_emotions

        emotion = summarize_emotions(emotion_probs, fps, list(baseline.frame_indices), seg_dicts)
    result = AnalysisResult(
        video_path=video_path,
        fps=fps,
        n_frames=int(X.shape[0]),
        clip_class=clip_class,
        tau=float(deviation.tau),
        baseline=baseline.summary(),
        segments=seg_dicts,
        aggregates=_aggregates(segments, deviation.elevated),
        params={
            "baseline": config.get("baseline", {}),
            "deviation": config.get("deviation", {}),
            "threshold": config.get("threshold", {}),
            "segmentation": config.get("segmentation", {}),
            "taxonomy": config.get("taxonomy", {}),
            "face_gates": config.get("face", {}).get("gates", {}),
        },
        warnings=warnings,
        subject_id=subject_id,
        clip_id=clip_id,
        stability_tag=stab,
        baseline_mode=str(config.get("baseline", {}).get("mode", "personal")),
        deviation_smooth=deviation.d_smooth,
        elevated=deviation.elevated,
        emotion=emotion,
    )

    if output_dir is not None:
        out = ensure_dir(output_dir)
        stem = clip_id or Path(video_path).stem
        write_result_json(result, out / f"{stem}_result.json")
        write_segments_csv(segments, out / f"{stem}_segments.csv")
        if config.get("output", {}).get("save_timeline_plot", True):
            plot_timeline(
                deviation.d_smooth,
                deviation.tau,
                segments,
                clip_class,
                out / f"{stem}_timeline.png",
                fps=fps,
            )
    return result


def run_pipeline(
    video_path: str,
    config: dict[str, Any],
    baseline_override: tuple[float, float] | None = None,
    output_dir: str | Path | None = None,
    subject_id: str | None = None,
    clip_id: str | None = None,
    face_result: FaceTrackResult | None = None,
    features: np.ndarray | None = None,
) -> AnalysisResult:
    """Full pipeline.

    Phase 4/5 bridge:
    - If ``features`` provided, skip face/feature extractors.
    - Else attempt FaceTracker + FeatureExtractor (implemented in Phase 5).
    """
    frames, fps = load_video(video_path)
    valid: np.ndarray
    X: np.ndarray

    if features is not None:
        X = np.asarray(features, dtype=float)
        if face_result is not None:
            valid = np.asarray(face_result.valid, dtype=bool)
        else:
            valid = np.all(np.isfinite(X), axis=1)
    else:
        from src.face import FaceTracker
        from src.features import build_extractor
        from src.features.interpolate import interpolate_short_gaps

        cfg = dict(config)
        cfg["_runtime_fps"] = fps
        face_mode = str(config.get("face", {}).get("mode", "landmarker")).lower()
        if face_mode == "auto":
            # Small frames (<=256 px) are already single-face crops (e.g. FER-2013 clips);
            # real camera / phone videos go through MediaPipe face detection + crop.
            h, w = frames[0].shape[:2] if frames else (0, 0)
            max_side = int(config.get("face", {}).get("auto_direct_max_side", 256))
            face_mode = "direct_crop" if max(h, w) <= max_side else "landmarker"
        gate_warnings: list[str] = []

        if face_mode in {"direct_crop", "direct", "fer_crop"}:
            # Frames are already single-face crops (e.g. FER-2013 temporal clips).
            valid = np.ones(len(frames), dtype=bool)
            crops = list(frames)
            face_result = FaceTrackResult(crops=crops, valid=valid)
        else:
            tracker = FaceTracker(cfg)
            try:
                face_result = tracker.process(frames)
            finally:
                tracker.close()

            valid = np.asarray(face_result.valid, dtype=bool)
            if not np.any(valid):
                raise RuntimeError(
                    f"No faces detected in video: {video_path}. "
                    "Check lighting/framing or landmarker model."
                )

            from src.face.quality import apply_landmark_gates

            valid, gate_warnings = apply_landmark_gates(
                face_result.landmarks, valid, config
            )
            if not np.any(valid):
                raise RuntimeError(
                    f"All frames rejected by pose/jitter gates: {video_path}."
                )
            crops = face_result.crops

        ftype = config.get("features", {}).get("type", "landmarks")
        extractor = build_extractor(ftype, config)
        extractor.fit_or_load()
        if (
            ftype == "landmarks"
            and hasattr(extractor, "transform_landmarks")
            and face_mode not in {"direct_crop", "direct", "fer_crop"}
        ):
            X = extractor.transform_landmarks(face_result.landmarks, valid)
        else:
            if ftype == "landmarks" and face_mode in {"direct_crop", "direct", "fer_crop"}:
                raise RuntimeError(
                    "features.type=landmarks requires face.mode=landmarker "
                    "(need FaceLandmarker landmarks)."
                )
            X = extractor.transform(crops, valid)

        max_gap = float(config.get("face", {}).get("max_missing_interp_seconds", 0.20))
        X, valid = interpolate_short_gaps(X, valid, fps, max_gap)

        emotion_probs = _emotion_probs(ftype, X, crops, valid, config)

        result = run_from_features(
            X=X,
            valid=valid,
            fps=fps,
            config=config,
            video_path=video_path,
            baseline_override=baseline_override,
            output_dir=output_dir,
            subject_id=subject_id,
            clip_id=clip_id,
            emotion_probs=emotion_probs,
        )
        if gate_warnings:
            result.warnings = list(result.warnings) + gate_warnings
            # refresh JSON if exported
            if output_dir is not None:
                from src.visualize import write_result_json

                stem = clip_id or Path(video_path).stem
                write_result_json(result, Path(output_dir) / f"{stem}_result.json")
        return result

    return run_from_features(
        X=X,
        valid=valid,
        fps=fps,
        config=config,
        video_path=video_path,
        baseline_override=baseline_override,
        output_dir=output_dir,
        subject_id=subject_id,
        clip_id=clip_id,
    )
