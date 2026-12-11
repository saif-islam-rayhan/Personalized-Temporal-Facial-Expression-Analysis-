# Phase 7 — Learning-based Upgrade

## What we added

- Clip-level feature vector from segments (`src/classify/features.py`)
- RandomForest classifier (`src/classify/ml.py`)
- Backend switch: `taxonomy.backend: rules | ml`
- Training script on synthetic clips
- Rules vs ML comparison JSON

## Features used by ML

`K, D_max, D_sum, D_mean, M_peak, M_mean, stab_mean, N_return, return_ratio, end_elevated`

These are **interpretable** temporal features — not raw pixels.

## Train / compare

```bash
PYTHONPATH=. python scripts/generate_synthetic_clips.py
PYTHONPATH=. python scripts/train_ml_classifier.py
```

Outputs:
- `models/clip_rf.joblib`
- `experiments/ml/rules_vs_ml.json`
- `experiments/ml/feature_importance.json`

## Usage

```yaml
taxonomy:
  backend: ml
  ml_model_path: models/clip_rf.joblib
```

Default remains **rules** for thesis interpretability.
