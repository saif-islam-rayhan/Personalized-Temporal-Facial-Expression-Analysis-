# Phase 3 — Custom Capture Protocol

## Purpose

Record controlled clips that **naturally match** Transient / Persistent / Recurrent definitions, so ground truth is reliable.

## Gear

- Phone or webcam, **fixed** on tripod/stand
- Front face, eye-level, plain background
- Stable indoor light (no strong backlight)
- 720p+ @ 25/30 fps, landscape or portrait consistent per study
- Quiet room; audio optional (not required for v1)

## Subject instructions (script)

Record **separate files** per condition. Always start with ≥ **8 seconds looking neutrally** at the camera (blink normally, do not smile).

### Clip 1 — Transient
1. Neutral 8 s  
2. Smile (or other expression) briefly (~0.5–1.2 s)  
3. Return to neutral ≥ 3 s  

Filename: `sXX_transient_01.mp4`

### Clip 2 — Persistent
1. Neutral 8 s  
2. Produce expression and **hold** ≥ 4 s (until told stop)  
3. Optional short neutral at end (not required)

Filename: `sXX_persistent_01.mp4`

### Clip 3 — Recurrent
1. Neutral 8 s  
2. Brief expression (~0.6–1.0 s)  
3. Neutral ≥ 2 s  
4. Brief expression again (~0.6–1.0 s)  
5. Neutral ≥ 2 s  

Filename: `sXX_recurrent_01.mp4`

### Optional Clip 4 — Free
Watch a short funny/neutral clip or talk casually (for qualitative demo only).

## Operator checklist (per subject)

- [ ] Consent signed  
- [ ] Subject ID assigned (`s01`…) — store mapping offline, not in public repo if identifiable  
- [ ] Camera fixed; face fully in frame  
- [ ] All 3 required clips recorded  
- [ ] Quick visual QC (focus, lighting, no second person)  
- [ ] Files copied to `data/raw/custom/<subject_id>/`  
- [ ] Annotation JSON created (or queued)

## Minimum sample plan

| Week | Action |
|------|--------|
| 1 | Pilot 2 subjects, refine script timing |
| 2 | Record 6–8 subjects |
| 3 | Record remaining to ≥ 12; double-annotate |

## Privacy

- Prefer storing identifiable videos **locally** / encrypted drive.
- Public Git repo: keep only anonymized IDs + annotations; add `data/raw/` to `.gitignore`.
- Faces are biometric-adjacent data — follow your university ethics guidance.
