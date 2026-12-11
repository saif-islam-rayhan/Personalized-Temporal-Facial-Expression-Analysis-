# Phase 3 — DISFA Usage Notes

## Why DISFA

- 27 subjects, long spontaneous videos while watching eliciting content
- Per-frame **AU intensity** (12 AUs) — ideal feature vector \(\mathbf{x}_t\) for baseline-relative deviation
- Good for testing thresholding / segmentation **before** custom data is large

## Access

Request via the official DISFA project/distribution page (university email + license).  
Do **not** redistribute raw DISFA in a public repo.

## Recommended PTFEA use

1. For each subject video, estimate baseline from an early window with low mean AU activity (or first 8 s if reasonably calm).
2. Build \(\mathbf{x}_t\) from AU intensities → compute \(d_t\) and segments with Phase 2 rules.
3. Two evaluation modes:
   - **Unsupervised/rule qualitative:** timeline plots + case studies
   - **Supervised subset:** manually annotate T/P/R for ≥ 1 clip-worth window per subject using `ANNOTATION_GUIDELINE.md`

## Pitfall

Spontaneous AU activity may not look like clean Happy→Neutral scripts. Prefer DISFA for **method validation of deviation/segmentation**, and custom/RAVDESS-synthetic for **clean taxonomy metrics**.
