@extends('layouts.admin')

@section('title', 'Compare')
@section('heading', 'Compare analyses')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.analyses.index') }}">Analyses</a> / Compare @endsection

@php
    use App\Support\ResearchMetrics as RM;
    $side = function ($x) {
        if (! $x) return null;
        $r = $x->result_json ?? []; $agg = $r['aggregates'] ?? []; $segs = $r['segments'] ?? []; $fps = (float) ($r['fps'] ?? 0);
        return [
            'a' => $x,
            'rows' => [
                'Class' => $x->clip_class ?? '—',
                'Feature backend' => $x->feature_backend ?? 'fer',
                'Baseline' => $x->baseline_mode.' · '.$x->baseline_seconds.'s',
                'Episodes K' => $agg['K'] ?? '—',
                'Returns' => $agg['N_return'] ?? '—',
                'Longest episode' => isset($agg['D_max']) ? round($agg['D_max'], 1).'s' : '—',
                'Total time away' => isset($agg['D_sum']) ? round($agg['D_sum'], 1).'s' : '—',
                'Peak deviation' => isset($agg['M_peak']) ? round($agg['M_peak'], 2) : '—',
                'Threshold τ' => $x->tau !== null ? round($x->tau, 3) : '—',
                'Ends elevated' => isset($agg['end_elevated']) ? ($agg['end_elevated'] ? 'yes' : 'no') : '—',
                'Baseline emotion' => $r['emotion']['baseline_emotion'] ?? '—',
                'Emotion sequence' => implode(' → ', $r['emotion']['sequence'] ?? []) ?: '—',
                'Runtime' => $x->duration_ms ? round($x->duration_ms / 1000, 1).'s' : '—',
            ],
            'timeline' => [
                'duration' => $fps > 0 ? round(($r['n_frames'] ?? 0) / $fps, 2) : (collect($segs)->max('end_s') ?? 1),
                'tau' => $x->tau,
                'cal' => isset($r['calibration']['start_s']) ? [$r['calibration']['start_s'], $r['calibration']['end_s']] : null,
                'color' => RM::classColor($x->clip_class),
                'segments' => collect($segs)->map(fn ($s) => ['start' => (float) $s['start_s'], 'end' => (float) $s['end_s'], 'peak' => (float) $s['peak'], 'mean' => (float) $s['mean'], 'returned' => (bool) ($s['returned_to_baseline'] ?? false)])->values(),
            ],
        ];
    };
    $A = $side($a); $B = $side($b);
@endphp

@section('content')
<section class="a-card">
    <form class="cmp-pick" method="GET" action="{{ route('admin.analyses.compare') }}">
        @foreach(['a' => $a, 'b' => $b] as $key => $cur)
            <div class="a-field" style="margin:0;">
                <label for="pick-{{ $key }}">Analysis {{ strtoupper($key) }}</label>
                <select id="pick-{{ $key }}" name="{{ $key }}">
                    @foreach($options as $o)
                        <option value="{{ $o->uuid }}" @selected($cur && $cur->uuid === $o->uuid)>{{ Str::limit($o->original_filename, 46) }} — {{ explode('/', (string) $o->clip_class)[0] }} · {{ $o->created_at?->format('M j H:i') }}</option>
                    @endforeach
                </select>
            </div>
            @if($key === 'a')<span class="muted" style="padding-bottom:.6rem;text-align:center">vs</span>@endif
        @endforeach
        <button class="btn btn-primary btn-sm" type="submit" style="margin-bottom:.1rem;"><x-icon name="compare" :size="15"/> Compare</button>
    </form>
</section>

@if(! $A || ! $B)
    <div class="a-card a-empty"><x-icon name="compare" :size="30"/><p>Pick two completed analyses to compare.</p></div>
@else
    <div class="a-grid g-2">
        @foreach(['A' => $A, 'B' => $B] as $label => $S)
            <section class="a-card a-hero k-{{ $S['a']->class_head ?? 'none' }}">
                <div class="a-card-h" style="margin-bottom:.4rem;">
                    <div><p style="margin:0">Analysis {{ $label }}</p><h2><a href="{{ route('admin.analyses.show', $S['a']->uuid) }}">{{ $S['a']->original_filename }}</a></h2></div>
                    @include('admin.partials.class-chip', ['class' => $S['a']->clip_class])
                </div>
                <div class="chart" data-chart="timeline" data-h="200" data-values="{{ json_encode($S['timeline']) }}"></div>
            </section>
        @endforeach
    </div>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Side by side</h2><p>Rows that differ are highlighted.</p></div></div>
        <div class="a-table-wrap">
            <table class="a-table cmp-table">
                <thead><tr><th>Measure</th><th>A</th><th>B</th></tr></thead>
                <tbody>
                @foreach($A['rows'] as $k => $va)
                    @php $vb = $B['rows'][$k]; $diff = (string) $va !== (string) $vb; @endphp
                    <tr><td>{{ $k }}</td><td class="{{ $diff ? 'diff' : '' }}">{{ $va }}</td><td class="{{ $diff ? 'diff' : '' }}">{{ $vb }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
