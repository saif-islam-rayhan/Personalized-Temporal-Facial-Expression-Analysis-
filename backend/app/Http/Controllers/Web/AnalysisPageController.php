<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Analysis;
use App\Services\PtfeaRunner;
use App\Support\AppSettings;
use App\Support\SampleClips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalysisPageController extends Controller
{
    public function create(): View
    {
        return view('public.analyze');
    }

    public function sample(string $kind, PtfeaRunner $runner): RedirectResponse
    {
        if (! AppSettings::get('public_uploads')) {
            return redirect()->route('analyze')->with('error', 'The public demo is paused right now.');
        }
        $clip = SampleClips::resolve($kind);
        abort_unless($clip !== null, 404);
        $stored = $runner->storePath($clip['path'], basename($clip['path']));

        $analysis = Analysis::create([
            'uuid' => $stored['uuid'],
            'original_filename' => $clip['label'],
            'video_path' => $stored['path'],
            'status' => 'pending',
            'baseline_mode' => 'personal',
            'baseline_seconds' => $clip['baseline'],
            'smooth' => 'moving_average',
            'feature_backend' => 'fer',
            'source' => 'sample',
        ]);

        $analysis = $runner->analyze($analysis);

        return redirect()
            ->route('analyses.show', $analysis->uuid)
            ->with(
                $analysis->status === 'done' ? 'success' : 'error',
                $analysis->status === 'done'
                    ? 'Sample '.$kind.' → '.$analysis->clip_class
                    : ('Sample failed: '.$analysis->error)
            );
    }

    public function store(Request $request, PtfeaRunner $runner): RedirectResponse
    {
        if (! AppSettings::get('public_uploads')) {
            return redirect()->route('analyze')->with('error', 'The public demo is paused right now.');
        }
        $data = $request->validate([
            'video' => ['required', 'file', 'max:'.(AppSettings::uploadLimitMb() * 1024)],
            'baseline_mode' => ['nullable', 'in:personal,global_clip'],
            'baseline_seconds' => ['nullable', 'numeric', 'min:3', 'max:30'],
            'smooth' => ['nullable', 'in:moving_average,median'],
            'feature_backend' => ['nullable', 'in:fer,landmarks'],
        ]);

        $stored = $runner->storeUpload($request->file('video'));

        $analysis = Analysis::create([
            'uuid' => $stored['uuid'],
            'original_filename' => $stored['filename'],
            'video_path' => $stored['path'],
            'status' => 'pending',
            'baseline_mode' => $data['baseline_mode'] ?? 'personal',
            'baseline_seconds' => (float) ($data['baseline_seconds'] ?? AppSettings::get('default_baseline_seconds')),
            'smooth' => $data['smooth'] ?? AppSettings::get('default_smooth'),
            'feature_backend' => $data['feature_backend'] ?? AppSettings::get('default_backend'),
            'source' => 'upload',
        ]);

        $analysis = $runner->analyze($analysis);

        return redirect()
            ->route('analyses.show', $analysis->uuid)
            ->with(
                $analysis->status === 'done' ? 'success' : 'error',
                $analysis->status === 'done'
                    ? 'Analysis completed: '.$analysis->clip_class
                    : ('Analysis failed: '.$analysis->error)
            );
    }

    public function show(string $uuid): View
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();

        return view('public.result', compact('analysis'));
    }
}
