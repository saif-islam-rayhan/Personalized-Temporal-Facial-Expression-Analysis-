# Phase 6 Exit Checklist

## Required exits

- [x] Baseline quality checks expanded
- [x] Pose / jitter gating
- [x] Threshold remains person-adaptive (`percentile + k·std`)
- [x] Smoothing selectable (moving average / median)
- [x] Personal vs global baseline ablation hooks
- [x] Stability tag (secondary)
- [x] Ablation configs + runner script
- [x] CLI overrides (`--baseline-mode`, `--smooth`, `--overlay`)
- [x] Tests (12 passed including Phase 6)
- [x] Ablation shows personalization gain

## Ready for Phase 7?

**Optional.** Rule-based system is strong; Phase 7 can add a learned segment classifier.  
Otherwise jump to Phase 8 evaluation protocol / Phase 9 demo.
