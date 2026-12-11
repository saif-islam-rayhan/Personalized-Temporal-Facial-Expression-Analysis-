<?php

namespace App\Support;

/** Read-only checks of the machine and the Python engine, for the admin panel. */
class SystemHealth
{
    public static function checks(): array
    {
        $root = rtrim((string) config('ptfea.repo_root'), '/');
        $file = fn (string $label, string $path) => ['label' => $label, 'ok' => is_file($path), 'detail' => str_replace($root.'/', '', $path)];

        return [
            ['label' => 'Python interpreter', 'ok' => is_file((string) config('ptfea.python')), 'detail' => (string) config('ptfea.python')],
            ['label' => 'Analyze script', 'ok' => is_file((string) config('ptfea.analyze_script')), 'detail' => str_replace($root.'/', '', (string) config('ptfea.analyze_script'))],
            $file('FER ResNet18 weights', $root.'/models/fer/resnet18_fer2013.pt'),
            $file('MediaPipe face landmarker', $root.'/models/face_landmarker.task'),
            $file('Learned T/P/R head', $root.'/models/real_tpr_head.joblib'),
            $file('Real-face benchmark manifest', $root.'/data/raw/cremad_tpr/manifest.json'),
            ['label' => 'Upload storage writable', 'ok' => is_writable(storage_path('app')), 'detail' => 'storage/app'],
        ];
    }

    public static function resources(): array
    {
        $mem = [];
        if (is_readable('/proc/meminfo')) {
            foreach (file('/proc/meminfo') as $line) {
                if (preg_match('/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+)/', $line, $m)) {
                    $mem[$m[1]] = (int) $m[2] * 1024;
                }
            }
        }
        $disk = storage_path();
        $storageBytes = 0;
        $dir = storage_path('app/ptfea');
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $storageBytes += $f->getSize();
            }
        }

        return [
            'ram_total' => $mem['MemTotal'] ?? null,
            'ram_available' => $mem['MemAvailable'] ?? null,
            'swap_total' => $mem['SwapTotal'] ?? null,
            'swap_free' => $mem['SwapFree'] ?? null,
            'disk_total' => @disk_total_space($disk) ?: null,
            'disk_free' => @disk_free_space($disk) ?: null,
            'ptfea_storage' => $storageBytes,
            'load' => function_exists('sys_getloadavg') ? sys_getloadavg() : null,
            'cpus' => (int) (@shell_exec('nproc') ?: 0) ?: null,
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
        ];
    }

    public static function bytes(?float $b): string
    {
        if ($b === null) {
            return '—';
        }
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return number_format($b, $i >= 3 ? 1 : 0).' '.$u[$i];
    }
}
