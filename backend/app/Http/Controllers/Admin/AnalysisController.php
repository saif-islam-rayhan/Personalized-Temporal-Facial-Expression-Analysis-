<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Services\PtfeaRunner;
use App\Support\SampleClips;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalysisController extends Controller
{
    private const SORTS = ['created_at', 'original_filename', 'clip_class', 'status', 'segment_count', 'duration_ms', 'tau'];

    public function index(Request $request): View
    {
        $analyses = $this->filtered($request)->paginate((int) $request->integer('per_page', 15) ?: 15)->withQueryString();

        $counts = [
            'all' => Analysis::count(),
            'done' => Analysis::where('status', 'done')->count(),
            'failed' => Analysis::where('status', 'failed')->count(),
            'starred' => Analysis::where('is_starred', true)->count(),
        ];

        return view('admin.analyses.index', compact('analyses', 'counts'));
    }

    public function create(): View
    {
        return view('admin.analyses.create', ['mode' => 'upload']);
    }

    /** Same page as create, opened on the live camera tab. */
    public function live(): View
    {
        return view('admin.analyses.create', ['mode' => 'live']);
    }

    public function store(Request $request, PtfeaRunner $runner): RedirectResponse
    {
        $data = $request->validate([
            'video' => ['required', 'file', 'max:102400'],
            'baseline_mode' => ['nullable', 'in:personal,global_clip'],
            'baseline_seconds' => ['nullable', 'numeric', 'min:3', 'max:30'],
            'smooth' => ['nullable', 'in:moving_average,median'],
            'feature_backend' => ['nullable', 'in:fer,landmarks'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'in:camera'],
        ]);

        $stored = $runner->storeUpload($request->file('video'));

        $analysis = Analysis::create([
            'uuid' => $stored['uuid'],
            'original_filename' => $stored['filename'],
            'video_path' => $stored['path'],
            'status' => 'pending',
            'baseline_mode' => $data['baseline_mode'] ?? 'personal',
            'baseline_seconds' => (float) ($data['baseline_seconds'] ?? 8),
            'smooth' => $data['smooth'] ?? 'moving_average',
            'feature_backend' => $data['feature_backend'] ?? 'fer',
            'notes' => $data['notes'] ?? null,
            'source' => ($data['source'] ?? null) === 'camera' ? 'camera' : 'admin',
            'user_id' => $request->user()->id,
        ]);

        return $this->runAndRedirect($analysis, $runner, 'create', ($data['source'] ?? null) === 'camera' ? 'Live recording analyzed' : 'Uploaded and analyzed');
    }

    public function sample(string $kind, Request $request, PtfeaRunner $runner): RedirectResponse
    {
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
            'feature_backend' => $request->input('feature_backend') === 'landmarks' ? 'landmarks' : 'fer',
            'source' => 'sample',
            'user_id' => $request->user()->id,
        ]);

        return $this->runAndRedirect($analysis, $runner, 'sample', 'Ran sample "'.$kind.'"');
    }

    public function show(string $uuid): View
    {
        $analysis = Analysis::query()->with('user')->where('uuid', $uuid)->firstOrFail();

        $prev = Analysis::where('id', '<', $analysis->id)->orderByDesc('id')->value('uuid');
        $next = Analysis::where('id', '>', $analysis->id)->orderBy('id')->value('uuid');
        $history = ActivityLog::with('user')->where('subject', $analysis->uuid)->latest('created_at')->limit(10)->get();

        return view('admin.analyses.show', compact('analysis', 'prev', 'next', 'history'));
    }

    public function update(string $uuid, Request $request): RedirectResponse|JsonResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();
        $data = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_starred' => ['sometimes', 'boolean'],
            'original_filename' => ['sometimes', 'string', 'max:200'],
        ]);
        $analysis->update($data);

        $what = array_key_exists('is_starred', $data) ? ($data['is_starred'] ? 'Starred' : 'Unstarred') : 'Updated';
        ActivityLog::record('update', $what.' '.$analysis->original_filename, $analysis->uuid);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'is_starred' => $analysis->is_starred]);
        }

        return back()->with('success', 'Saved.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();
        $name = $analysis->original_filename;
        $this->deleteFiles($analysis);
        $analysis->delete();
        ActivityLog::record('delete', 'Deleted '.$name, $uuid);

        return redirect()->route('admin.analyses.index')->with('success', 'Analysis deleted.');
    }

    public function retry(string $uuid, PtfeaRunner $runner): RedirectResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();

        return $this->runAndRedirect($analysis, $runner, 'retry', 'Re-ran');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:delete,star,unstar'],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['string'],
        ]);
        $rows = Analysis::whereIn('uuid', $data['ids'])->get();

        foreach ($rows as $row) {
            match ($data['action']) {
                'delete' => tap($row, fn ($r) => $this->deleteFiles($r))->delete(),
                'star' => $row->update(['is_starred' => true]),
                'unstar' => $row->update(['is_starred' => false]),
            };
        }
        ActivityLog::record('bulk_'.$data['action'], ucfirst($data['action']).' '.$rows->count().' analyses');

        return back()->with('success', ucfirst($data['action']).': '.$rows->count().' analyses.');
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($request)->get();
        ActivityLog::record('export', 'Exported '.$rows->count().' analyses as CSV');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['uuid', 'file', 'status', 'class', 'feature_backend', 'baseline_mode', 'baseline_seconds', 'tau', 'K', 'D_max', 'M_peak', 'N_return', 'baseline_emotion', 'emotion_sequence', 'runtime_ms', 'source', 'starred', 'created_at']);
            foreach ($rows as $a) {
                $r = $a->result_json ?? [];
                fputcsv($out, [
                    $a->uuid, $a->original_filename, $a->status, $a->clip_class, $a->feature_backend, $a->baseline_mode,
                    $a->baseline_seconds, $a->tau, $a->segment_count, $r['aggregates']['D_max'] ?? null, $r['aggregates']['M_peak'] ?? null,
                    $r['aggregates']['N_return'] ?? null, $r['emotion']['baseline_emotion'] ?? null,
                    implode(' > ', $r['emotion']['sequence'] ?? []), $a->duration_ms, $a->source, $a->is_starred ? 1 : 0, $a->created_at,
                ]);
            }
            fclose($out);
        }, 'ptfea-analyses-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function json(string $uuid): JsonResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();

        return response()->json($analysis->result_json ?? [], 200, [
            'Content-Disposition' => 'attachment; filename="ptfea-'.$uuid.'.json"',
        ], JSON_PRETTY_PRINT);
    }

    public function video(string $uuid): BinaryFileResponse
    {
        $analysis = Analysis::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($analysis->video_path && is_file($analysis->video_path), 404);

        return response()->file($analysis->video_path);
    }

    public function compare(Request $request): View
    {
        $options = Analysis::where('status', 'done')->latest()->limit(200)->get(['uuid', 'original_filename', 'clip_class', 'created_at']);
        $a = $request->filled('a') ? Analysis::where('uuid', $request->string('a'))->first() : null;
        $b = $request->filled('b') ? Analysis::where('uuid', $request->string('b'))->first() : null;
        if (! $a && ! $b && $options->count() >= 2) {
            [$a, $b] = [Analysis::where('uuid', $options[0]->uuid)->first(), Analysis::where('uuid', $options[1]->uuid)->first()];
        }

        return view('admin.analyses.compare', compact('options', 'a', 'b'));
    }

    /** Quick search for the command palette. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->string('q'));
        $rows = Analysis::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn ($w) => $w->where('original_filename', 'like', "%{$q}%")
                ->orWhere('uuid', 'like', "{$q}%")->orWhere('clip_class', 'like', "%{$q}%")->orWhere('notes', 'like', "%{$q}%")))
            ->latest()->limit(8)->get(['uuid', 'original_filename', 'clip_class', 'status', 'created_at']);

        return response()->json($rows->map(fn ($a) => [
            'title' => $a->original_filename ?: $a->uuid,
            'meta' => trim(($a->clip_class ?? $a->status).' · '.$a->created_at?->diffForHumans()),
            'url' => route('admin.analyses.show', $a->uuid),
        ]));
    }

    private function filtered(Request $request): Builder
    {
        $q = Analysis::query();
        foreach (['status' => 'status', 'backend' => 'feature_backend', 'mode' => 'baseline_mode', 'source' => 'source'] as $param => $col) {
            if ($v = $request->string($param)->toString()) {
                $q->where($col, $v);
            }
        }
        if ($class = $request->string('class')->toString()) {
            $q->where('clip_class', 'like', $class.'%');
        }
        if ($request->boolean('starred')) {
            $q->where('is_starred', true);
        }
        if ($search = $request->string('q')->toString()) {
            $q->where(fn ($inner) => $inner->where('original_filename', 'like', "%{$search}%")
                ->orWhere('uuid', 'like', "%{$search}%")->orWhere('notes', 'like', "%{$search}%"));
        }
        if ($from = $request->date('from')) {
            $q->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('to')) {
            $q->where('created_at', '<=', $to->endOfDay());
        }
        $sort = in_array($request->string('sort')->toString(), self::SORTS, true) ? $request->string('sort')->toString() : 'created_at';
        $dir = $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';

        return $q->orderBy($sort, $dir)->orderByDesc('id');
    }

    private function runAndRedirect(Analysis $analysis, PtfeaRunner $runner, string $action, string $verb): RedirectResponse
    {
        try {
            $analysis = $runner->analyze($analysis);
        } catch (\Throwable $e) {
            $analysis->update(['status' => 'failed', 'error' => $e->getMessage()]);
            $analysis = $analysis->fresh();
        }
        $ok = $analysis->status === 'done';
        ActivityLog::record($action, $verb.' '.$analysis->original_filename.' → '.($ok ? $analysis->clip_class : 'failed'), $analysis->uuid);

        return redirect()
            ->route('admin.analyses.show', $analysis->uuid)
            ->with($ok ? 'success' : 'error', $ok ? 'Analysis completed: '.$analysis->clip_class : 'Analysis failed: '.str($analysis->error)->limit(300));
    }

    /** Remove uploaded video + result folder for an analysis stored under storage/app/ptfea. */
    private function deleteFiles(Analysis $analysis): void
    {
        $base = realpath(storage_path('app/ptfea'));
        foreach (['uploads', 'results'] as $kind) {
            $dir = realpath(storage_path('app/ptfea/'.$kind.'/'.$analysis->uuid));
            if ($base && $dir && str_starts_with($dir, $base.DIRECTORY_SEPARATOR) && is_dir($dir)) {
                \Illuminate\Support\Facades\File::deleteDirectory($dir);
            }
        }
    }
}
