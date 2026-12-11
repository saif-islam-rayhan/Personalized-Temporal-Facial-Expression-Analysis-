<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Analysis;
use App\Services\PtfeaRunner;
use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisController extends Controller
{
    public function store(Request $request, PtfeaRunner $runner): JsonResponse
    {
        abort_unless(AppSettings::get('public_uploads'), 403, 'Public uploads are disabled.');
        $data = $request->validate([
            'video' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm,application/octet-stream', 'max:'.(AppSettings::uploadLimitMb() * 1024)],
            'baseline_mode' => ['nullable', 'in:personal,global_clip'],
            'baseline_seconds' => ['nullable', 'numeric', 'min:3', 'max:30'],
            'smooth' => ['nullable', 'in:moving_average,median'],
            'feature_backend' => ['nullable', 'in:fer,landmarks'],
        ]);

        $file = $request->file('video');
        $stored = $runner->storeUpload($file);

        $analysis = Analysis::create([
            'uuid' => $stored['uuid'],
            'original_filename' => $stored['filename'],
            'video_path' => $stored['path'],
            'status' => 'pending',
            'baseline_mode' => $data['baseline_mode'] ?? 'personal',
            'baseline_seconds' => (float) ($data['baseline_seconds'] ?? AppSettings::get('default_baseline_seconds')),
            'smooth' => $data['smooth'] ?? AppSettings::get('default_smooth'),
            'feature_backend' => $data['feature_backend'] ?? AppSettings::get('default_backend'),
            'source' => 'api',
        ]);

        $analysis = $runner->analyze($analysis);

        return response()->json($this->transform($analysis), $analysis->status === 'done' ? 201 : 422);
    }

    public function show(string $uuid): JsonResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();

        return response()->json($this->transform($analysis));
    }

    public function timeline(string $uuid): BinaryFileResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($analysis->timeline_path && is_file($analysis->timeline_path), 404);

        return response()->file($analysis->timeline_path);
    }

    private function transform(Analysis $a): array
    {
        return [
            'uuid' => $a->uuid,
            'status' => $a->status,
            'original_filename' => $a->original_filename,
            'clip_class' => $a->clip_class,
            'baseline_mode' => $a->baseline_mode,
            'baseline_seconds' => $a->baseline_seconds,
            'smooth' => $a->smooth,
            'feature_backend' => $a->feature_backend,
            'tau' => $a->tau,
            'segment_count' => $a->segment_count,
            'baseline_emotion' => $a->result_json['emotion']['baseline_emotion'] ?? null,
            'emotion_sequence' => $a->result_json['emotion']['sequence'] ?? [],
            'result' => $a->result_json,
            'error' => $a->error,
            'timeline_url' => $a->timeline_path ? url('/api/analyses/'.$a->uuid.'/timeline') : null,
            'created_at' => $a->created_at,
        ];
    }
}
