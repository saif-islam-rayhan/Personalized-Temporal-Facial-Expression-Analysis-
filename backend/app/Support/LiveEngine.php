<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * The real-time webcam engine (scripts/live_server.py).
 *
 * The browser talks to it directly on 127.0.0.1 (video frames never pass through PHP).
 * Requests carry a token derived from APP_KEY; the engine derives the same value
 * from backend/.env, or gets it from PTFEA_LIVE_TOKEN when Laravel starts it.
 */
class LiveEngine
{
    public static function url(): string
    {
        return 'http://127.0.0.1:'.config('ptfea.live_port', 8765);
    }

    public static function token(): string
    {
        return hash('sha256', 'ptfea-live|'.config('app.key'));
    }

    public static function healthy(): bool
    {
        try {
            return Http::timeout(1)->withHeaders(['X-PTFEA-Live' => self::token()])
                ->get(self::url().'/health')->ok();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Start the engine in the background if it is not already answering. */
    public static function start(string $origin): array
    {
        if (self::healthy()) {
            return ['ok' => true, 'state' => 'ready'];
        }
        if (! config('ptfea.live_autostart') || app()->environment('testing')) {
            return ['ok' => false, 'state' => 'offline', 'message' => 'Live engine is not running.'];
        }
        $python = config('ptfea.python');
        $script = config('ptfea.live_script');
        if (! is_file($python) || ! is_file($script)) {
            return ['ok' => false, 'state' => 'offline', 'message' => 'Python or live_server.py not found.'];
        }
        $root = config('ptfea.repo_root');
        $origins = implode(',', array_unique(['http://127.0.0.1:8000', 'http://localhost:8000', $origin]));
        $cmd = sprintf(
            'cd %s && PYTHONPATH=%s PTFEA_LIVE_TOKEN=%s PTFEA_LIVE_PORT=%d PTFEA_LIVE_ORIGINS=%s setsid nohup %s -u %s > %s 2>&1 < /dev/null &',
            escapeshellarg($root), escapeshellarg($root), escapeshellarg(self::token()), (int) config('ptfea.live_port'),
            escapeshellarg($origins), escapeshellarg($python), escapeshellarg($script),
            escapeshellarg(storage_path('logs/live-engine.log'))
        );
        exec($cmd);

        return ['ok' => true, 'state' => 'starting'];
    }
}
