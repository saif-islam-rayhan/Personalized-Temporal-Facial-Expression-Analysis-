# Phase 2 Exit Checklist

## Required exits

- [x] Baseline formally defined (\(\mathcal{B}_i, \boldsymbol{\mu}_i, \boldsymbol{\sigma}_i\), quality check)
- [x] Deviation metric defined (default z-score L2 + smoothing)
- [x] Person-specific threshold \(\tau_i\) defined
- [x] Segmentation rules (min duration, gap merge, return check)
- [x] Segment feature set (duration, peak, mean, stability, return)
- [x] Transient / Persistent / Recurrent decision rules with priority order
- [x] Worked examples matching project idea
- [x] Default params locked in `configs/default.yaml`
- [x] Pseudocode + module mapping
- [x] Output JSON schema sketched

## Files produced

| File | Purpose |
|------|---------|
| `FORMAL_DEFINITIONS.md` | Math + rules (source of truth) |
| `ALGORITHM_PSEUDOCODE.md` | Implementation blueprint |
| `DECISION_TREE.md` | Visual T/P/R tree |
| `WORKED_EXAMPLES.md` | Numeric toy cases |
| `PHASE2_EXIT_CHECKLIST.md` | This file |
| `../../configs/default.yaml` | Tunable defaults |

## Ready for Phase 3?

**Yes.** Next: dataset strategy + annotation guideline that uses these exact rules for ground-truth T/P/R labels.
