# Phase 5 Exit Checklist

## Required exits

- [x] Face detect + crop + landmarks (MediaPipe FaceLandmarker)
- [x] Landmark geometry feature extractor (16-D)
- [x] Missing-frame short-gap interpolation
- [x] Pipeline end-to-end wiring for real video
- [x] CLI `python -m src.run` works on face video
- [x] Timeline / JSON / CSV exports from real runs
- [x] Smoke E2E: Transient / Persistent / Recurrent all OK
- [x] Unit tests for face + landmarks + taxonomy (7 passed)
- [x] Baseline sigma floor (z-score stability)
- [x] MVP notes documenting warp limitation

## Deferred

- [ ] Deep FER embedding backend (optional later)
- [ ] OpenFace AU live extraction
- [ ] Gradio UI (Phase 9)

## Ready for Phase 6?

**Yes** — harden thresholds, confidence gating, personalization ablations on real captures.
