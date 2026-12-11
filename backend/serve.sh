#!/usr/bin/env bash
# Start the PTFEA web app (http://127.0.0.1:8000) and the live camera engine (127.0.0.1:8765).
# Usage: ./serve.sh
set -euo pipefail
cd "$(dirname "$0")"
ROOT="$(cd .. && pwd)"
LOG="$(pwd)/storage/logs/live-engine.log"
TOKEN="$(php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Support\LiveEngine::token();')"
if ! curl -s --max-time 1 -H "X-PTFEA-Live: $TOKEN" http://127.0.0.1:8765/health >/dev/null; then
  echo "Starting live engine…"
  (cd "$ROOT" && PYTHONPATH="$ROOT" PTFEA_LIVE_TOKEN="$TOKEN" setsid nohup "$ROOT/.venv/bin/python" -u scripts/live_server.py \
      > "$LOG" 2>&1 < /dev/null &) 2>/dev/null || true
fi
echo "Web app: http://127.0.0.1:8000   (admin@ptfea.local / password)"
PHP_INI_SCAN_DIR=":$(pwd)/php" exec php artisan serve --host=127.0.0.1 --port=8000
