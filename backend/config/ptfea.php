<?php

return [
    'repo_root' => env('PTFEA_REPO_ROOT', dirname(base_path())),
    'python' => env('PTFEA_PYTHON', dirname(base_path()).'/.venv/bin/python'),
    'analyze_script' => env('PTFEA_ANALYZE_SCRIPT', dirname(base_path()).'/scripts/analyze_for_api.py'),
    // CREMA-D actor whose clips back the 'real face' sample buttons
    'real_sample_actor' => env('PTFEA_REAL_SAMPLE_ACTOR', '1001'),
    'timeout_seconds' => (int) env('PTFEA_TIMEOUT', 300),
    // real-time webcam engine (scripts/live_server.py), bound to 127.0.0.1 only
    'live_script' => env('PTFEA_LIVE_SCRIPT', dirname(base_path()).'/scripts/live_server.py'),
    'live_port' => (int) env('PTFEA_LIVE_PORT', 8765),
    'live_autostart' => (bool) env('PTFEA_LIVE_AUTOSTART', true),
];
