#!/usr/bin/env bash
# Download CREMA-D video takes (public, ODbL) for real-face T/P/R evaluation.
# Usage: bash scripts/download_cremad.sh [first_actor] [last_actor]   (default 1001 1012, ~190 MB)
# Training set for FER domain adaptation (all 6 emotions, actors 1013-1091, ~2 GB):
#   EMOS="NEU HAP SAD ANG FEA DIS" bash scripts/download_cremad.sh 1013 1091
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/data/raw/cremad/flv"
BASE="https://media.githubusercontent.com/media/CheyneyComputerScience/CREMA-D/master/VideoFlash"
FIRST="${1:-1001}"; LAST="${2:-1012}"; EMOS="${EMOS:-NEU HAP ANG DIS}"
mkdir -p "$OUT"; cd "$OUT"
for a in $(seq "$FIRST" "$LAST"); do
  for s in DFA ITH IWW TAI MTI IWL TIE IOM ITS TSI WSI; do
    for e in $EMOS; do
      f="${a}_${s}_${e}_XX.flv"; [ -s "$f" ] || echo "$BASE/$f"
    done
  done
done | xargs -P 12 -n 1 sh -c 'curl -sSL --fail -o "$(basename "$0")" "$0" 2>/dev/null || rm -f "$(basename "$0")"'
echo "CREMA-D takes: $(ls "$OUT" | wc -l) files in $OUT"
