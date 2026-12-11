"""Pose / jitter gates for landmark tracks (Phase 6 hardening)."""

from __future__ import annotations

from typing import Any

import numpy as np

# MediaPipe indices
_LEFT_EYE = 33
_RIGHT_EYE = 263
_NOSE = 1
_CHIN = 152
_FOREHEAD = 10


def estimate_pose_proxy(landmarks: np.ndarray) -> dict[str, float]:
    """Rough pose proxies from normalized landmarks.

    yaw_proxy > 0 ≈ turned right; pitch_proxy > 0 ≈ chin down.
    Values are dimensionless (normalized by inter-ocular distance).
    """
    pts = np.asarray(landmarks, dtype=float)[:, :2]
    le, re = pts[_LEFT_EYE], pts[_RIGHT_EYE]
    nose = pts[_NOSE]
    iod = float(np.linalg.norm(le - re))
    iod = max(iod, 1e-6)
    eye_mid = (le + re) / 2.0
    yaw = float((nose[0] - eye_mid[0]) / iod)
    # vertical: nose relative to eye-chin line
    chin = pts[_CHIN]
    forehead = pts[_FOREHEAD]
    face_h = float(np.linalg.norm(forehead - chin))
    face_h = max(face_h, 1e-6)
    pitch = float((nose[1] - eye_mid[1]) / face_h)
    roll = float((le[1] - re[1]) / iod)
    return {"yaw": yaw, "pitch": pitch, "roll": roll, "iod": iod}


def apply_landmark_gates(
    landmarks: list[np.ndarray | None],
    valid: np.ndarray,
    config: dict[str, Any],
) -> tuple[np.ndarray, list[str]]:
    """Invalidate frames with extreme pose or sudden landmark jumps.

    Returns updated valid mask and warning strings.
    """
    face_cfg = config.get("face", {})
    gate_cfg = face_cfg.get("gates", {})
    if not bool(gate_cfg.get("enabled", True)):
        return np.asarray(valid, dtype=bool).copy(), []

    max_yaw = float(gate_cfg.get("max_yaw", 0.45))
    max_roll = float(gate_cfg.get("max_roll", 0.35))
    max_pitch = float(gate_cfg.get("max_pitch", 0.55))
    max_jump = float(gate_cfg.get("max_landmark_jump", 0.08))  # normalized units

    valid = np.asarray(valid, dtype=bool).copy()
    warnings: list[str] = []
    n_pose = 0
    n_jump = 0
    prev = None

    for i, lm in enumerate(landmarks):
        if not valid[i] or lm is None:
            prev = None
            continue
        pose = estimate_pose_proxy(lm)
        if abs(pose["yaw"]) > max_yaw or abs(pose["roll"]) > max_roll or abs(pose["pitch"]) > max_pitch:
            valid[i] = False
            n_pose += 1
            prev = None
            continue
        if prev is not None:
            # compare a stable subset: eyes + nose + mouth corners
            idx = np.array([33, 263, 1, 61, 291], dtype=int)
            jump = float(np.mean(np.linalg.norm(lm[idx, :2] - prev[idx, :2], axis=1)))
            if jump > max_jump:
                valid[i] = False
                n_jump += 1
                prev = None
                continue
        prev = np.asarray(lm, dtype=float)

    if n_pose:
        warnings.append(f"Rejected {n_pose} frames for extreme pose proxy.")
    if n_jump:
        warnings.append(f"Rejected {n_jump} frames for landmark jitter.")
    return valid, warnings
