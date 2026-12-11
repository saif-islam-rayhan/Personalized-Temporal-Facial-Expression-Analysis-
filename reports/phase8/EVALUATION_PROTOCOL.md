# Phase 8 — Evaluation Protocol

## Metrics

| Metric | Target |
|--------|--------|
| Clip Accuracy | T/P/R/(BaselineStable) |
| Macro-F1 | class imbalance robustness |
| Confusion matrix | error patterns |
| Personalization gain | personal vs global_clip accuracy |
| Rules vs ML | held-out synthetic |

Optional later (with human annotations):
- Segment IoU
- Duration MAE
- Return-latency error

## Splits

- Synthetic: generated with seeds; ML uses stratified 70/30
- Smoke ablation: fixed scripted cases (demo evidence)
- Real custom/RAVDESS: subject-independent (when collected)

## Reproduce

```bash
PYTHONPATH=. python scripts/evaluate_all.py
```

See `RESULTS.md` in this folder after running.
