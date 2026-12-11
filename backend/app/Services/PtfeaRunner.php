<?php

namespace App\Services;

use App\Models\Analysis;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

class PtfeaRunner
{
    public function analyze(Analysis $analysis): Analysis
    {
        $analysis->update(['status' => 'running', 'error' => null]);

        $outdir = storage_path('app/ptfea/results/'.$analysis->uuid);
        if (! is_dir($outdir)) {
            mkdir($outdir, 0775, true);
        }

        $python = config('ptfea.python');
        $script = config('ptfea.analyze_script');
        $timeout = (int) config('ptfea.timeout_seconds', 300);

        if (! is_file($python)) {
            throw new RuntimeException("Python binary not found: {$python}");
        }
        if (! is_file($script)) {
            throw new RuntimeException("Analyze script not found: {$script}");
        }
        if (! is_file($analysis->video_path)) {
            throw new RuntimeException("Video not found: {$analysis->video_path}");
        }

        $repoRoot = config('ptfea.repo_root');
        $started = hrtime(true);
        $process = Process::path($repoRoot)->timeout($timeout)->env([
            'PYTHONPATH' => $repoRoot,
        ])->run([
            $python,
            $script,
            '--video', $analysis->video_path,
            '--outdir', $outdir,
            '--baseline-mode', $analysis->baseline_mode,
            '--baseline-seconds', (string) $analysis->baseline_seconds,
            '--smooth', $analysis->smooth,
            '--feature-backend', $analysis->feature_backend ?: 'fer',
            '--clip-id', $analysis->uuid,
        ]);

        $durationMs = (int) ((hrtime(true) - $started) / 1e6);

        if ($process->failed()) {
            $analysis->update([
                'duration_ms' => $durationMs,
                'status' => 'failed',
                'error' => trim($process->errorOutput()."\n".$process->output()) ?: 'Python process failed',
            ]);

            return $analysis->fresh();
        }

        $payload = json_decode($process->output(), true);
        if (! is_array($payload) || empty($payload['ok'])) {
            $analysis->update([
                'duration_ms' => $durationMs,
                'status' => 'failed',
                'error' => $payload['error'] ?? ('Invalid JSON from Python: '.$process->output()),
            ]);

            return $analysis->fresh();
        }

        $result = $payload['result'] ?? [];
        $artifacts = $payload['artifacts'] ?? [];

        $analysis->update([
            'status' => 'done',
            'duration_ms' => $durationMs,
            'clip_class' => $result['class'] ?? null,
            'tau' => $result['calibration']['tau'] ?? null,
            'segment_count' => $result['aggregates']['K'] ?? null,
            'result_json' => $result,
            'timeline_path' => $artifacts['timeline'] ?? null,
            'result_path' => $artifacts['json'] ?? null,
            'error' => null,
        ]);

        return $analysis->fresh();
    }

    public function storePath(string $sourcePath, string $displayName): array
    {
        if (! is_file($sourcePath)) {
            throw new RuntimeException("Demo clip not found: {$sourcePath}");
        }

        $uuid = (string) Str::uuid();
        $dir = storage_path('app/ptfea/uploads/'.$uuid);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $displayName) ?: 'video.mp4';
        $dest = $dir.'/'.$safe;
        if (! copy($sourcePath, $dest)) {
            throw new RuntimeException("Could not copy demo clip to {$dest}");
        }

        return [
            'uuid' => $uuid,
            'path' => $dest,
            'filename' => $displayName,
        ];
    }

    public function storeUpload(UploadedFile $file): array
    {
        $uuid = (string) Str::uuid();
        $dir = storage_path('app/ptfea/uploads/'.$uuid);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()) ?: 'video.mp4';
        $file->move($dir, $safe);

        return [
            'uuid' => $uuid,
            'path' => $dir.'/'.$safe,
            'filename' => $file->getClientOriginalName(),
        ];
    }
}
