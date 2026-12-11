# Phase 3 Exit Checklist

## Required exits

- [x] Dataset comparison table across public + custom options
- [x] Locked hybrid strategy (Custom + DISFA + RAVDESS-synthetic)
- [x] Annotation guideline aligned with Phase 2 rules
- [x] JSON schema + 3 example annotations (T/P/R)
- [x] Custom capture protocol + consent template
- [x] RAVDESS synthetic construction guide
- [x] DISFA usage notes
- [x] Annotation tracker CSV
- [x] `.gitignore` for raw videos

## Files produced

| File | Purpose |
|------|---------|
| `DATASET_COMPARISON.md` | What exists vs PTFEA needs |
| `DATASET_STRATEGY.md` | Locked data plan |
| `ANNOTATION_GUIDELINE.md` | Labeler instructions |
| `ANNOTATION_SCHEMA.md` | JSON fields + validation |
| `CUSTOM_CAPTURE_PROTOCOL.md` | How to film T/P/R |
| `CONSENT_FORM_TEMPLATE.md` | Ethics draft |
| `RAVDESS_SYNTHETIC_BUILD.md` | Fast synthetic clips |
| `DISFA_USAGE_NOTES.md` | AU feature path |
| `../../data/annotations/examples/*.json` | Examples |
| `../../data/annotations/annotation_tracker.csv` | Progress sheet |

## Still user-side (not blocking Phase 4 docs/design)

- [ ] Actually download RAVDESS
- [ ] Request/download DISFA
- [ ] Film ≥ 2 pilot subjects
- [ ] Double-annotate first batch

## Ready for Phase 4?

**Yes.** Architecture design can proceed using the schema + configs; data collection runs in parallel.
