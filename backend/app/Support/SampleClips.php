<?php

namespace App\Support;

/** Built-in demo clips shared by the public analyzer and the admin panel. */
class SampleClips
{
    public const KINDS = ['transient', 'persistent', 'recurrent', 'real_transient', 'real_persistent', 'real_recurrent'];

    /** @return array{path: string, label: string, baseline: float}|null */
    public static function resolve(string $kind): ?array
    {
        $real = (string) config('ptfea.real_sample_actor', '1001');
        $map = [
            'transient' => ['file' => 'data/raw/fer_tpr/fer_transient.mp4', 'label' => 'FER Transient (Neutral→Happy→Neutral)', 'baseline' => 8],
            'persistent' => ['file' => 'data/raw/fer_tpr/fer_persistent.mp4', 'label' => 'FER Persistent (Neutral→Happy held)', 'baseline' => 8],
            'recurrent' => ['file' => 'data/raw/fer_tpr/fer_recurrent.mp4', 'label' => 'FER Recurrent (Happy repeats)', 'baseline' => 8],
            // Real faces: CREMA-D same-actor clips built by scripts/build_cremad_tpr.py
            'real_transient' => ['file' => "data/raw/cremad_tpr/actor_{$real}/transient_happy.mp4", 'label' => "CREMA-D actor {$real} · Transient (real face)", 'baseline' => null],
            'real_persistent' => ['file' => "data/raw/cremad_tpr/actor_{$real}/persistent_happy.mp4", 'label' => "CREMA-D actor {$real} · Persistent (real face)", 'baseline' => null],
            'real_recurrent' => ['file' => "data/raw/cremad_tpr/actor_{$real}/recurrent_happy.mp4", 'label' => "CREMA-D actor {$real} · Recurrent (real face)", 'baseline' => null],
        ];
        if (! isset($map[$kind])) {
            return null;
        }

        $root = rtrim((string) config('ptfea.repo_root'), '/');

        return [
            'path' => $root.'/'.$map[$kind]['file'],
            'label' => $map[$kind]['label'],
            'baseline' => (float) ($map[$kind]['baseline'] ?? self::manifestCalibration($root, $map[$kind]['file']) ?? 6.5),
        ];
    }

    /** Calibration window (leading neutral block) recorded for a built real-face clip. */
    private static function manifestCalibration(string $root, string $relative): ?float
    {
        $manifest = $root.'/data/raw/cremad_tpr/manifest.json';
        if (! is_file($manifest)) {
            return null;
        }
        foreach (json_decode((string) file_get_contents($manifest), true)['clips'] ?? [] as $clip) {
            if (($clip['path'] ?? null) === $relative) {
                return (float) $clip['calibration_seconds'];
            }
        }

        return null;
    }
}
