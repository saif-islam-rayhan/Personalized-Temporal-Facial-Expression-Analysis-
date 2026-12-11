# Phase 4 — CLI & Config Wiring

## CLI

```bash
PYTHONPATH=. python -m src.run \
  --video data/raw/custom/s01/transient_01.mp4 \
  --config configs/default.yaml \
  --outdir experiments/runs/s01_transient \
  --subject-id s01 \
  --clip-id custom_s01_transient_01
```

Manual baseline override (from annotation):

```bash
PYTHONPATH=. python -m src.run \
  --video ... \
  --baseline-start 0.0 \
  --baseline-end 8.0
```

## Outputs (per run)

| File | Content |
|------|---------|
| `*_result.json` | Class, tau, segments, aggregates |
| `*_segments.csv` | Segment table |
| `*_timeline.png` | Deviation curve + threshold + spans |

## Config ownership

| Key | Owner module |
|-----|----------------|
| `face.*` | `FaceTracker` |
| `features.type` | `build_extractor` |
| `baseline.*` | `fit_baseline` |
| `deviation.*` / `threshold.*` | `compute_deviation` |
| `segmentation.*` | `build_segments` |
| `taxonomy.*` | `classify_tpr` |
| `output.*` | `run_from_features` exporters |

## Programmatic API (tests / notebooks)

```python
from src.io_utils import load_config
from src.pipeline import run_from_features

cfg = load_config("configs/default.yaml")
result = run_from_features(X, valid, fps=30.0, config=cfg)
print(result.clip_class)
```

Full video path becomes available after Phase 5 face/features land.
