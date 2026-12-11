@extends('layouts.admin')

@section('title', $analysis->original_filename)
@section('heading', $analysis->original_filename)
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.analyses.index') }}">Analyses</a> / {{ Str::limit($analysis->uuid, 8, '') }} @endsection

@php
    use App\Support\ResearchMetrics as RM;
    $res = $analysis->result_json ?? [];
    $agg = $res['aggregates'] ?? [];
    $segs = $res['segments'] ?? [];
    $cal = $res['calibration'] ?? [];
    $head = $analysis->class_head ?? 'none';
    $fps = (float) ($res['fps'] ?? 0);
    $duration = $fps > 0 ? ($res['n_frames'] ?? 0) / $fps : (collect($segs)->max('end_s') ?? 0);
    $num = fn ($v, $d = 2) => is_numeric($v) ? number_format((float) $v, $d) : '—';
    $timelineData = [
        'duration' => round($duration, 2),
        'tau' => $analysis->tau,
        'cal' => isset($cal['start_s']) ? [$cal['start_s'], $cal['end_s']] : null,
        'color' => RM::classColor($analysis->clip_class),
        'segments' => collect($segs)->map(fn ($s) => ['start' => (float) $s['start_s'], 'end' => (float) $s['end_s'], 'peak' => (float) $s['peak'], 'mean' => (float) $s['mean'], 'returned' => (bool) ($s['returned_to_baseline'] ?? false)])->values(),
    ];
    $hasVideo = $analysis->video_path && is_file($analysis->video_path);
@endphp

@section('actions')
    <div class="a-pn">
        <a class="a-icon-btn {{ $prev ? '' : 'dis' }}" href="{{ $prev ? route('admin.analyses.show', $prev) : '#' }}" title="Previous analysis" @if(!$prev) aria-disabled="true" style="opacity:.35;pointer-events:none" @endif><x-icon name="chevron-left"/></a>
        <a class="a-icon-btn" href="{{ $next ? route('admin.analyses.show', $next) : '#' }}" title="Next analysis" @if(!$next) aria-disabled="true" style="opacity:.35;pointer-events:none" @endif><x-icon name="chevron-right"/></a>
    </div>
    <form method="POST" action="{{ route('admin.analyses.retry', $analysis->uuid) }}" data-busy="Re-running this clip…">@csrf<button class="btn btn-soft btn-sm" type="submit"><x-icon name="refresh" :size="15"/><span>Re-run</span></button></form>
    <form method="POST" action="{{ route('admin.analyses.destroy', $analysis->uuid) }}" data-confirm="Delete this analysis and its files?">@csrf @method('DELETE')<button class="btn btn-danger btn-sm" type="submit"><x-icon name="trash" :size="15"/><span>Delete</span></button></form>
@endsection

@section('content')
<section class="a-card a-hero k-{{ $head }} reveal-up">
    <div class="a-hero-top">
        <div>
            <div style="display:flex;gap:.6rem;align-items:center;">
                @include('admin.partials.status', ['status' => $analysis->status])
                <button type="button" class="star-btn {{ $analysis->is_starred ? 'on' : '' }}" data-star="{{ route('admin.analyses.update', $analysis->uuid) }}" aria-label="Toggle star"><x-icon name="star" :size="18"/></button>
            </div>
            <div class="cls">{{ $analysis->clip_class ? explode('/', $analysis->clip_class)[0] : 'No result' }}@if($res['stability_tag'] ?? null)<small>{{ $res['stability_tag'] }}</small>@endif</div>
            <p>{{ RM::classExplain($analysis->clip_class ?? '') }}</p>
        </div>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap;">
            <a class="btn btn-soft btn-sm" href="{{ route('admin.analyses.json', $analysis->uuid) }}"><x-icon name="download" :size="15"/> JSON</a>
            <a class="btn btn-soft btn-sm" href="{{ route('admin.analyses.compare', ['a' => $analysis->uuid]) }}"><x-icon name="compare" :size="15"/> Compare</a>
            <button class="btn btn-soft btn-sm" type="button" data-copy="{{ $analysis->uuid }}"><x-icon name="file" :size="15"/> Copy UUID</button>
        </div>
    </div>
    <div class="a-meta">
        <span class="tag">features: {{ $analysis->feature_backend ?? 'fer' }}</span>
        <span class="tag">baseline: {{ $analysis->baseline_mode }} · {{ $num($analysis->baseline_seconds, 1) }}s</span>
        <span class="tag">smooth: {{ $analysis->smooth }}</span>
        <span class="tag">source: {{ $analysis->source ?? 'upload' }}</span>
        @if($analysis->duration_ms)<span class="tag">runtime: {{ number_format($analysis->duration_ms / 1000, 1) }}s</span>@endif
        @if($analysis->user)<span class="tag">by {{ $analysis->user->name }}</span>@endif
        <span class="tag" title="{{ $analysis->created_at }}">{{ $analysis->created_at?->diffForHumans() }}</span>
    </div>
    <div class="a-stats">
        <div><small>Episodes K</small><b>{{ $agg['K'] ?? '—' }}</b></div>
        <div><small>Returns</small><b>{{ $agg['N_return'] ?? '—' }}</b></div>
        <div><small>Longest (D max)</small><b>{{ isset($agg['D_max']) ? $num($agg['D_max'], 1).'s' : '—' }}</b></div>
        <div><small>Total time (D sum)</small><b>{{ isset($agg['D_sum']) ? $num($agg['D_sum'], 1).'s' : '—' }}</b></div>
        <div><small>Peak (M)</small><b>{{ $num($agg['M_peak'] ?? null, 1) }}</b></div>
        <div><small>Threshold τ</small><b>{{ $num($analysis->tau) }}</b></div>
    </div>
</section>

@if($analysis->error)
    <div class="a-alert err" style="margin-top:1rem;"><x-icon name="alert"/><div><strong>Pipeline error</strong><pre style="white-space:pre-wrap;margin:.4rem 0 0;font-size:.8rem;">{{ Str::limit($analysis->error, 2000) }}</pre></div></div>
@endif

<div class="a-grid g-main">
    <section class="a-card">
        <div class="a-card-h">
            <div><h2>Episode timeline</h2><p>Each block is one departure from the personal baseline: width = duration, height = peak deviation, white tick = mean. ↩ = returned to baseline.</p></div>
        </div>
        @if($analysis->status === 'done')
            <div class="chart" data-chart="timeline" data-h="240" data-values="{{ json_encode($timelineData) }}"></div>
        @else
            <div class="a-empty"><x-icon name="analyses" :size="28"/><p>No timeline: the analysis did not complete.</p></div>
        @endif

        @if($segs)
            <div class="a-table-wrap" style="margin-top:1rem;">
                <table class="a-table">
                    <thead><tr><th>#</th><th class="num">Start</th><th class="num">End</th><th class="num">Duration</th><th class="num">Peak</th><th class="num">Mean</th><th class="num">Stability σ</th><th>Returned</th></tr></thead>
                    <tbody>
                    @foreach($segs as $i => $s)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td class="num">{{ $num($s['start_s'], 1) }}s</td>
                            <td class="num">{{ $num($s['end_s'], 1) }}s</td>
                            <td class="num">{{ $num($s['duration_s'], 1) }}s</td>
                            <td class="num">{{ $num($s['peak']) }}</td>
                            <td class="num">{{ $num($s['mean']) }}</td>
                            <td class="num">{{ $num($s['stability_std'] ?? null) }}</td>
                            <td>@if($s['returned_to_baseline'] ?? false)<span class="st done"><x-icon name="check"/>Yes</span>@else<span class="st running"><x-icon name="clock"/>No</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div>
        <section class="a-card">
            <div class="a-card-h"><div><h2>Video</h2></div>@if($hasVideo)<a class="a-link" href="{{ route('admin.analyses.video', $analysis->uuid) }}" download>Download</a>@endif</div>
            @if($hasVideo)
                <video class="a-video" src="{{ route('admin.analyses.video', $analysis->uuid) }}" controls preload="metadata"></video>
            @else
                <div class="a-empty"><x-icon name="film" :size="28"/><p>Source video is no longer on disk.</p></div>
            @endif
        </section>

        <section class="a-card">
            <div class="a-card-h"><div><h2>Notes</h2><p>Private to admins. Searchable from the list.</p></div></div>
            <form class="notes-form" method="POST" action="{{ route('admin.analyses.update', $analysis->uuid) }}">
                @csrf @method('PATCH')
                <div class="a-field"><textarea name="notes" placeholder="e.g. participant smiled at the prompt at 9s; lighting changed at 12s">{{ old('notes', $analysis->notes) }}</textarea></div>
                <button class="btn btn-primary btn-sm" type="submit"><x-icon name="check" :size="15"/> Save notes</button>
            </form>
        </section>

        <section class="a-card">
            <div class="a-card-h"><div><h2>Personal baseline</h2></div></div>
            <dl class="a-kv">
                <dt>Window</dt><dd>{{ isset($cal['start_s']) ? $num($cal['start_s'], 1).'–'.$num($cal['end_s'], 1).'s ('.($cal['n_frames'] ?? '?').' frames)' : '—' }}</dd>
                <dt>‖μ‖</dt><dd>{{ $num($cal['mu_norm'] ?? null, 3) }}</dd>
                <dt>Mean σ</dt><dd>{{ $num($cal['mean_sigma'] ?? null, 4) }}</dd>
                <dt>Frames · fps</dt><dd>{{ $res['n_frames'] ?? '—' }} · {{ $fps ?: '—' }}</dd>
                @foreach(array_merge($cal['warnings'] ?? [], $res['warnings'] ?? []) as $w)<dt>Warning</dt><dd style="color:var(--warn)">{{ $w }}</dd>@endforeach
            </dl>
        </section>
    </div>
</div>

@include('partials.emotion', ['emo' => $res['emotion'] ?? null])

@if($analysis->timeline_path && file_exists($analysis->timeline_path))
    <details class="a-card">
        <summary>Deviation plot from the Python engine <x-icon name="chevron-right" :size="16"/></summary>
        <img src="{{ url('/api/analyses/'.$analysis->uuid.'/timeline') }}" alt="Deviation timeline rendered by the Python pipeline" style="border-radius:12px;background:#fff;">
    </details>
@endif

<div class="a-grid g-2">
    <details class="a-card">
        <summary>Result JSON <x-icon name="chevron-right" :size="16"/></summary>
        <pre class="a-json">{{ json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
    </details>
    <section class="a-card">
        <div class="a-card-h"><div><h2>History</h2></div></div>
        @if($history->isEmpty())
            <p class="muted" style="margin:0;">No admin actions on this analysis yet.</p>
        @else
            <ul class="feed">
                @foreach($history as $log)
                    <li><span class="dot"><x-icon name="zap" :size="15"/></span><div>{{ $log->description }}<time>{{ $log->user?->name ?? 'System' }} · {{ $log->created_at?->diffForHumans() }}</time></div></li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
