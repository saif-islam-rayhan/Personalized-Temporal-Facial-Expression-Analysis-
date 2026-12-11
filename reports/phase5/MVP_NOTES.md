# Phase 5 — MVP Implementation Notes

## Done

1. **MediaPipe Tasks FaceLandmarker** tracker (`src/face/tracker.py`)
   - VIDEO mode, single face
   - Square crop + normalized landmarks `(N, 2)`
2. **Landmark geometry features** (`src/features/landmarks.py`) — 16-D mouth/eye/brow ratios
3. **Short-gap feature interpolation** (`src/features/interpolate.py`)
4. **Pipeline wiring** for real videos (`src/pipeline.py`)
5. **Sigma floor** in baseline to stop z-score explosions on near-constant dims
6. **Smoke assets**
   - `data/raw/smoke/portrait.jpg`
   - `scripts/make_smoke_videos.py` → transient/persistent/recurrent mp4 shells
   - `scripts/run_smoke_e2e.py` → face track + expression injection + T/P/R
7. **Model** at `models/face_landmarker.task`

## How to run

```bash
cd /home/md-rayhan/ptfea
source .venv/bin/activate
PYTHONPATH=. python scripts/make_smoke_videos.py
PYTHONPATH=. python scripts/run_smoke_e2e.py
PYTHONPATH=. python -m src.run --video data/raw/smoke/smoke_transient.mp4 --outdir experiments/runs/raw_cli
PYTHONPATH=. pytest -q
```

> `src.run` on warp-only smoke mp4s often yields `BaselineStable` because FaceLandmarker is robust to crude pixel warps. Use `run_smoke_e2e.py` (or a real expression video) to demo T/P/R.

## Real video CLI

```bash
PYTHONPATH=. python -m src.run \
  --video path/to/your_face_video.mp4 \
  --config configs/default.yaml \
  --outdir experiments/runs/my_clip \
  --baseline-start 0 --baseline-end 8
```

## Known limitation

Synthetic still-image mouth warps do **not** reliably change MediaPipe landmarks/blendshapes. Controlled feature injection is used for taxonomy smoke tests; scientific claims should use real custom / RAVDESS / DISFA videos (Phase 3).

## Next (Phase 6)

- Threshold / smoothing hardening on real captures
- Baseline quality checks with FER-neutral cues (optional)
- Pose/confidence gating
- Ablation hooks (personal vs global baseline)
