<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Site-wide settings an admin can change from Settings: branding, analysis defaults
 * and public-site switches. Stored as key/value rows, cached until the next save.
 */
class AppSettings
{
    public const CACHE_KEY = 'ptfea.app_settings';

    /** Folder under public/ that holds uploaded branding images. */
    public const BRAND_DIR = 'uploads/branding';

    public const DEFAULTS = [
        'site_name' => 'PTFEA',
        'site_tagline' => 'Personalized Temporal Facial Expression Analysis',
        'contact_email' => null,
        'logo_path' => null,
        'favicon_path' => null,
        'show_admin_link' => true,
        'default_backend' => 'fer',
        'default_baseline_seconds' => 8.0,
        'default_smooth' => 'moving_average',
        'max_upload_mb' => 100,
        'public_uploads' => true,
    ];

    public const DEFAULT_FAVICON = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='14' fill='%2307131f' stroke='%232ec4b6' stroke-width='2'/%3E%3Cpath d='M6 20h6l3-9 4 13 3-7h4' fill='none' stroke='%23e7d7b8' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E";

    private const BOOLS = ['show_admin_link', 'public_uploads'];

    private const FLOATS = ['default_baseline_seconds'];

    private const INTS = ['max_upload_mb'];

    private static ?array $memo = null;

    private static ?array $brandMemo = null;

    public static function all(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }
        $stored = [];
        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, function () {
                return Schema::hasTable('settings') ? Setting::query()->pluck('value', 'key')->all() : [];
            });
        } catch (\Throwable $e) {
            report($e);
        }
        $out = self::DEFAULTS;
        foreach ($stored as $k => $v) {
            if (array_key_exists($k, self::DEFAULTS)) {
                $out[$k] = self::cast($k, $v);
            }
        }

        return self::$memo = $out;
    }

    public static function get(string $key, mixed $fallback = null): mixed
    {
        return self::all()[$key] ?? $fallback;
    }

    /** Save several keys at once; unknown keys are ignored. */
    public static function put(array $values): void
    {
        foreach ($values as $k => $v) {
            if (! array_key_exists($k, self::DEFAULTS)) {
                continue;
            }
            if (is_bool($v)) {
                $v = $v ? '1' : '0';
            }
            Setting::query()->updateOrCreate(['key' => $k], ['value' => $v === null ? null : (string) $v]);
        }
        self::flush();
    }

    public static function flush(): void
    {
        self::$memo = null;
        self::$brandMemo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** Effective upload cap in MB: the admin setting, never above what PHP accepts. */
    public static function uploadLimitMb(): int
    {
        $php = min(self::iniBytes(ini_get('upload_max_filesize')), self::iniBytes(ini_get('post_max_size')));
        $phpMb = $php > 0 ? max(1, intdiv($php, 1048576)) : PHP_INT_MAX;

        return max(1, min((int) self::get('max_upload_mb', 100), $phpMb));
    }

    public static function iniBytes(string|false|null $v): int
    {
        $v = trim((string) $v);
        if ($v === '' || $v === '-1' || $v === '0') {
            return 0;
        }
        $n = (float) $v;

        return (int) match (strtoupper(substr($v, -1))) {
            'G' => $n * 1073741824,
            'M' => $n * 1048576,
            'K' => $n * 1024,
            default => $n,
        };
    }

    /** Values the layouts need: name, tagline, logo and favicon URLs. */
    public static function brand(): array
    {
        if (self::$brandMemo !== null) {
            return self::$brandMemo;
        }
        $s = self::all();
        $url = fn (?string $p) => $p && File::exists(public_path($p)) ? asset($p).'?v='.filemtime(public_path($p)) : null;
        $logo = $url($s['logo_path']);

        return self::$brandMemo = [
            'name' => $s['site_name'] ?: 'PTFEA',
            'long' => mb_strlen($s['site_name'] ?: 'PTFEA') > 14,
            'tagline' => $s['site_tagline'],
            'email' => $s['contact_email'],
            'logo' => $logo,
            'favicon' => $url($s['favicon_path']) ?? $logo ?? self::DEFAULT_FAVICON,
            'admin_link' => (bool) $s['show_admin_link'],
        ];
    }

    private static function cast(string $k, mixed $v): mixed
    {
        if ($v === null) {
            return self::DEFAULTS[$k];
        }

        return match (true) {
            in_array($k, self::BOOLS, true) => $v === '1' || $v === 1 || $v === true || $v === 'true',
            in_array($k, self::FLOATS, true) => (float) $v,
            in_array($k, self::INTS, true) => (int) $v,
            default => $v,
        };
    }
}
