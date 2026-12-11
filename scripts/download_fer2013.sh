#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$ROOT/data/raw/fer2013"
OUT="$ROOT/data/raw/fer2013/train.csv.zip"
if [[ -f "$OUT" ]]; then
  echo "Exists: $OUT"
  exit 0
fi
curl -L --fail -o "$OUT" \
  "https://huggingface.co/datasets/DerrickUnleashed/FER-2013/resolve/main/train.csv.zip"
ls -lh "$OUT"
