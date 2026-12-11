#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
export PYTHONPATH=.

if [[ ! -d .venv ]]; then
  python3 -m venv .venv
fi
# shellcheck disable=SC1091
source .venv/bin/activate
pip install -q -r requirements.txt
bash scripts/download_models.sh

echo "== pytest =="
pytest -q

echo "== public dataset: FER-2013 =="
bash scripts/download_fer2013.sh

echo "== pretrained ImageNet ResNet18 → fine-tune on FER-2013 =="
CKPT="models/fer/resnet18_fer2013.pt"
if [[ "${FORCE_FINETUNE:-0}" == "1" || ! -f "$CKPT" ]]; then
  # v2: full FER-2013 (28.7k), stratified 80/10/10, full fine-tune (~1 h on 16-core CPU)
  PYTHONUNBUFFERED=1 python -u scripts/finetune_fer_v2.py --epochs 18
else
  echo "Using existing checkpoint: $CKPT (set FORCE_FINETUNE=1 to retrain)"
fi

echo "== build FER Neutral/Happy T-P-R videos =="
python scripts/build_fer_tpr_videos.py

echo "== FER embedding/logits PTFEA E2E (personal baseline → T/P/R) =="
python scripts/run_fer_embedding_e2e.py

echo "== landmark smoke videos =="
python scripts/make_smoke_videos.py
python scripts/run_smoke_e2e.py

echo "== ablation personal vs global =="
python scripts/run_ablation_personal_vs_global.py

echo "== synthetic + ML =="
python scripts/generate_synthetic_clips.py
python scripts/train_ml_classifier.py

echo "== evaluation =="
python scripts/evaluate_all.py

echo "== real-face benchmark: CREMA-D same-actor T/P/R clips =="
bash scripts/download_cremad.sh
python scripts/build_cremad_tpr.py
python scripts/eval_real_videos.py --backends fer,landmarks,fer:global_clip

echo "== CLI sample (landmarks) =="
python -m src.run --video data/raw/smoke/smoke_transient.mp4 \
  --outdir experiments/runs/full_project_cli --clip-id full_project_cli --baseline-mode personal

echo "== CLI sample (fine-tuned FER logits) =="
python -m src.run --video data/raw/fer_tpr/fer_transient.mp4 \
  --overlay configs/fer_embedding.yaml \
  --outdir experiments/runs/full_project_fer_cli --clip-id full_project_fer_cli --baseline-mode personal

echo "== Laravel migrate + seed + tests =="
if command -v php >/dev/null 2>&1; then
  (
    cd "$ROOT/backend"
    php artisan migrate --force --seed
    php artisan test
  )
  echo "Laravel: cd backend && php artisan serve --host=127.0.0.1 --port=8000"
else
  echo "PHP not found; skip Laravel migrate"
fi

echo "FULL PROJECT OK"
echo "Demo UI: PYTHONPATH=. python demo/app.py"
echo "Laravel: http://127.0.0.1:8000  (analyze / admin)"
echo "FER E2E summary: experiments/runs/fer_embedding_e2e/summary.json"
echo "Fine-tune metrics: experiments/fer_finetune_v2/metrics.json"
echo "Real-face results: experiments/real_eval/RESULTS.md"
