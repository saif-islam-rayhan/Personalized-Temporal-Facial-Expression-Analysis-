#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$ROOT/models" "$ROOT/data/raw/smoke"
MODEL="$ROOT/models/face_landmarker.task"
PORTRAIT="$ROOT/data/raw/smoke/portrait.jpg"

if [[ ! -f "$MODEL" ]]; then
  curl -L --fail -o "$MODEL" \
    "https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task"
  echo "Downloaded $MODEL"
else
  echo "Model exists: $MODEL"
fi

if [[ ! -f "$PORTRAIT" ]]; then
  curl -L --fail -o "$PORTRAIT" \
    "https://storage.googleapis.com/mediapipe-assets/portrait.jpg"
  echo "Downloaded $PORTRAIT"
else
  echo "Portrait exists: $PORTRAIT"
fi
