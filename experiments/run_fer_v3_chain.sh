#!/usr/bin/env bash
# FER v3 chain: CREMA-D crops -> fine-tune -> real-face feature cache -> learned T/P/R head.
set -euo pipefail
cd "$(dirname "$0")/.."
export PYTHONPATH=.
PY=.venv/bin/python
while pgrep -f "download_cremad.sh 1013" >/dev/null; do sleep 20; done
echo "== download done: $(ls data/raw/cremad/flv | wc -l) files"
$PY -u scripts/extract_cremad_crops.py --first 1013 --last 1091
$PY -u scripts/finetune_fer_v3.py --epochs 8
$PY -u scripts/cache_real_features.py --out experiments/real_cache_v3 \
    --fer-checkpoint models/fer/resnet18_fer_v3.pt --reuse-lmk-from experiments/real_cache
$PY -u scripts/train_real_tpr_classifier.py --cache experiments/real_cache_v3 \
    --out experiments/real_learned_v3 --model-out models/real_tpr_head_v3.joblib
echo "== chain finished"
