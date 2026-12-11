<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Support\AppSettings;
use App\Support\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SettingsController extends Controller
{
    public const TABS = [
        'general' => ['General', 'settings', 'Site name, logo and contact'],
        'analysis' => ['Analysis', 'analyses', 'Defaults for new runs and the public demo'],
        'account' => ['Account & security', 'shield', 'Your profile, password and sessions'],
        'system' => ['System', 'cpu', 'Engine checks, resources and the Python bridge'],
        'maintenance' => ['Maintenance', 'refresh', 'Clean-up, cache and backups'],
    ];

    public function __invoke(Request $request, ?string $tab = null): View
    {
        $tab ??= 'general';
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $data = ['tab' => $tab, 'tabs' => self::TABS, 'app' => AppSettings::all(), 'brandNow' => AppSettings::brand()];

        if ($tab === 'analysis') {
            $data['phpLimitMb'] = intdiv(min(
                AppSettings::iniBytes(ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
                AppSettings::iniBytes(ini_get('post_max_size')) ?: PHP_INT_MAX,
            ), 1048576);
            $data['effectiveMb'] = AppSettings::uploadLimitMb();
        }
        if ($tab === 'account') {
            $data['sessions'] = $this->sessions($request);
        }
        if ($tab === 'system') {
            $data['settings'] = [
                'repo_root' => config('ptfea.repo_root'),
                'python' => config('ptfea.python'),
                'analyze_script' => config('ptfea.analyze_script'),
                'timeout_seconds' => config('ptfea.timeout_seconds'),
                'real_sample_actor' => config('ptfea.real_sample_actor'),
            ];
            $data['health'] = SystemHealth::checks();
            $data['res'] = SystemHealth::resources();
        }
        if ($tab === 'maintenance') {
            $data['counts'] = [
                'analyses' => Analysis::count(),
                'failed' => Analysis::where('status', 'failed')->count(),
                'activity' => ActivityLog::count(),
                'storage' => SystemHealth::resources()['ptfea_storage'] ?? 0,
                'db' => $this->dbPath() ? @filesize($this->dbPath()) : null,
            ];
        }

        return view('admin.settings', $data);
    }

    public function general(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:60'],
            'site_tagline' => ['nullable', 'string', 'max:140'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
            'show_admin_link' => ['nullable', 'boolean'],
        ], [
            'logo.mimes' => 'The logo must be a PNG, JPG or WebP image.',
            'logo.dimensions' => 'The logo must be between 32 and 4000 pixels on each side.',
            'favicon.mimes' => 'The favicon must be a PNG or ICO file.',
        ]);

        $old = AppSettings::all();
        $values = [
            'site_name' => trim($data['site_name']),
            'site_tagline' => $data['site_tagline'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'show_admin_link' => $request->boolean('show_admin_link'),
        ];
        foreach (['logo' => 'logo_path', 'favicon' => 'favicon_path'] as $field => $key) {
            if ($request->hasFile($field)) {
                $this->removeBrandFile($old[$key]);
                $values[$key] = $this->storeBrandFile($request->file($field), $field);
            } elseif ($request->boolean('remove_'.$field)) {
                $this->removeBrandFile($old[$key]);
                $values[$key] = null;
            }
        }
        AppSettings::put($values);

        $changed = collect($values)->filter(fn ($v, $k) => ($old[$k] ?? null) !== $v)->keys()
            ->map(fn ($k) => str_replace(['_path', '_'], ['', ' '], $k))->implode(', ');
        ActivityLog::record('settings', 'Updated general settings'.($changed ? ' ('.$changed.')' : ''));

        return redirect()->route('admin.settings', 'general')->with('success', 'General settings saved.');
    }

    public function analysis(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_backend' => ['required', 'in:fer,landmarks'],
            'default_baseline_seconds' => ['required', 'numeric', 'min:3', 'max:30'],
            'default_smooth' => ['required', 'in:moving_average,median'],
            'max_upload_mb' => ['required', 'integer', 'min:1', 'max:2048'],
            'public_uploads' => ['nullable', 'boolean'],
        ]);
        AppSettings::put([
            'default_backend' => $data['default_backend'],
            'default_baseline_seconds' => round((float) $data['default_baseline_seconds'] * 2) / 2,
            'default_smooth' => $data['default_smooth'],
            'max_upload_mb' => (int) $data['max_upload_mb'],
            'public_uploads' => $request->boolean('public_uploads'),
        ]);
        ActivityLog::record('settings', 'Updated analysis defaults');

        return redirect()->route('admin.settings', 'analysis')->with('success', 'Analysis settings saved.');
    }

    public function profile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);
        $user->name = $data['name'];
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();
        ActivityLog::record('profile', ! empty($data['password']) ? 'Changed own password' : 'Updated profile', (string) $user->id);

        return redirect()->route('admin.settings', 'account')->with('success', 'Profile saved.');
    }

    public function logoutOthers(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'That password is not correct.']);
        $user = $request->user();
        $n = 0;
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            $n = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        // Invalidate "remember me" cookies on other devices too.
        $user->setRememberToken(Str::random(60));
        $user->save();
        ActivityLog::record('security', 'Signed out other sessions ('.$n.')', (string) $user->id);

        return redirect()->route('admin.settings', 'account')->with('success', $n ? "Signed out {$n} other session".($n > 1 ? 's' : '').'.' : 'No other sessions were open.');
    }

    public function maintenance(Request $request, string $action): RedirectResponse|BinaryFileResponse
    {
        $back = fn (string $msg, string $kind = 'success') => redirect()->route('admin.settings', 'maintenance')->with($kind, $msg);

        switch ($action) {
            case 'cache':
                Artisan::call('optimize:clear');
                AppSettings::flush();
                ActivityLog::record('maintenance', 'Cleared application caches');

                return $back('Caches cleared: config, routes, views and application cache.');

            case 'failed':
                $n = 0;
                Analysis::where('status', 'failed')->each(function (Analysis $a) use (&$n) {
                    $a->deleteFiles();
                    $a->delete();
                    $n++;
                });
                ActivityLog::record('maintenance', "Deleted {$n} failed analyses");

                return $back($n ? "Deleted {$n} failed ".Str::plural('analysis', $n).'.' : 'There were no failed analyses.');

            case 'older':
                $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:3650']])['days'];
                $q = Analysis::where('created_at', '<', now()->subDays($days));
                if (! $request->boolean('include_starred')) {
                    $q->where('is_starred', false);
                }
                $n = 0;
                $q->each(function (Analysis $a) use (&$n) {
                    $a->deleteFiles();
                    $a->delete();
                    $n++;
                });
                ActivityLog::record('maintenance', "Deleted {$n} analyses older than {$days} days");

                return $back($n ? "Deleted {$n} ".Str::plural('analysis', $n)." older than {$days} days." : "Nothing is older than {$days} days.");

            case 'activity':
                $days = (int) $request->validate(['days' => ['required', 'integer', 'min:7', 'max:3650']])['days'];
                $n = ActivityLog::where('created_at', '<', now()->subDays($days))->delete();
                ActivityLog::record('maintenance', "Pruned {$n} activity entries older than {$days} days");

                return $back($n ? "Removed {$n} activity ".Str::plural('entry', $n).'.' : "No activity is older than {$days} days.");

            case 'backup':
                $path = $this->dbPath();
                if (! $path) {
                    return $back('Backups are only available for the SQLite database.', 'error');
                }
                $dir = storage_path('app/backups');
                File::ensureDirectoryExists($dir);
                foreach (File::glob($dir.'/*.sqlite') as $oldFile) {
                    if (filemtime($oldFile) < time() - 3600) {
                        @unlink($oldFile);
                    }
                }
                $tmp = $dir.'/ptfea-'.now()->format('Ymd-His').'-'.Str::random(6).'.sqlite';
                try {
                    DB::statement('VACUUM INTO ?', [$tmp]);
                } catch (\Throwable $e) {
                    File::copy($path, $tmp);
                }
                ActivityLog::record('maintenance', 'Downloaded a database backup');

                return response()->download($tmp, 'ptfea-backup-'.now()->format('Y-m-d-His').'.sqlite')->deleteFileAfterSend();
        }

        abort(404);
    }

    private function dbPath(): ?string
    {
        if (config('database.default') !== 'sqlite') {
            return null;
        }
        $p = config('database.connections.sqlite.database');

        return $p && $p !== ':memory:' && is_file($p) ? $p : null;
    }

    private function storeBrandFile(UploadedFile $file, string $kind): string
    {
        $dir = public_path(AppSettings::BRAND_DIR);
        File::ensureDirectoryExists($dir);
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'png');
        $name = $kind.'-'.Str::random(10).'.'.$ext;
        $file->move($dir, $name);

        return AppSettings::BRAND_DIR.'/'.$name;
    }

    private function removeBrandFile(?string $rel): void
    {
        if (! $rel || ! str_starts_with($rel, AppSettings::BRAND_DIR.'/')) {
            return;
        }
        $full = realpath(public_path($rel));
        $base = realpath(public_path(AppSettings::BRAND_DIR));
        if ($full && $base && str_starts_with($full, $base.DIRECTORY_SEPARATOR)) {
            @unlink($full);
        }
    }

    /** This user's open sessions, newest first, with a readable device label. */
    private function sessions(Request $request): array
    {
        $table = config('session.table', 'sessions');
        if (config('session.driver') !== 'database' || ! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)->where('user_id', $request->user()->id)->orderByDesc('last_activity')->limit(200)->get()
            ->map(fn ($s) => [
                'device' => self::device((string) $s->user_agent),
                'ip' => $s->ip_address,
                'last' => \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity),
                'current' => $s->id === $request->session()->getId(),
                'mobile' => (bool) preg_match('/Mobile|Android|iPhone|iPad/i', (string) $s->user_agent),
            ])->all();
    }

    public static function device(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'HeadlessChrome') => 'Headless Chrome',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            $ua === '' => 'Unknown browser',
            default => Str::limit($ua, 24),
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad/', $ua) => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $browser.($os ? ' on '.$os : '');
    }
}
