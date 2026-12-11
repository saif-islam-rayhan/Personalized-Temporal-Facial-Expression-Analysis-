@extends('layouts.public')

@section('title', ($analysis->clip_class ?? 'Result').' — PTFEA')

@php
    use App\Support\ResearchMetrics;
    $class = $analysis->clip_class ?? 'N/A';
    $tone = ResearchMetrics::classTone($class);
    $explain = ResearchMetrics::classExplain($class);
    $res = $analysis->result_json ?? [];
    $agg = $res['aggregates'] ?? [];
    $cal = $res['calibration'] ?? [];
    $segs = $res['segments'] ?? [];
    $emo = $res['emotion'] ?? null;
@endphp

@section('content')
<div class="page wide">
    <p><a class="muted" href="{{ route('analyze') }}">← Analyze another</a></p>

    @if(session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif

    <div class="panel result-hero {{ $tone }}">
        <p class="kicker">Baseline-relative class</p>
        <div class="big-class">{{ $class }}</div>
        <p class="lede" style="margin:0;">{{ $explain }}</p>
        <p style="margin-top:1rem;">
            <span class="badge {{ $analysis->status === 'failed' ? 'fail' : '' }}">{{ $analysis->status }}</span>
            <span class="muted"> · {{ $analysis->original_filename }}</span>
        </p>
    </div>

    <div class="stats">
        <div class="stat"><div class="k">Features</div><div class="v v-sm">{{ $analysis->feature_backend ?? 'fer' }}</div></div>
        <div class="stat"><div class="k">Baseline</div><div class="v v-sm">{{ $analysis->baseline_mode }}</div></div>
        <div class="stat"><div class="k">τ threshold</div><div class="v">{{ is_numeric($analysis->tau) ? number_format((float) $analysis->tau, 3) : '—' }}</div></div>
        <div class="stat"><div class="k">Segments K</div><div class="v">{{ $analysis->segment_count ?? 0 }}</div></div>
        <div class="stat"><div class="k">D<sub>max</sub></div><div class="v">{{ isset($agg['D_max']) ? number_format((float) $agg['D_max'], 2).'s' : '—' }}</div></div>
        <div class="stat"><div class="k">Returns</div><div class="v">{{ $agg['N_return'] ?? '—' }}</div></div>
    </div>

    @if($analysis->error)
        <div class="flash err">{{ $analysis->error }}</div>
    @endif

    @include('partials.emotion', ['emo' => $emo])

    @if($analysis->timeline_path && file_exists($analysis->timeline_path))
        <div class="panel">
            <h2 class="panel-title">Deviation timeline</h2>
            <p class="muted">Smoothed d<sub>t</sub> versus personal threshold τ. Elevated segments are the change episodes.</p>
            <img class="timeline-img" src="{{ url('/api/analyses/'.$analysis->uuid.'/timeline') }}" alt="Deviation timeline">
        </div>
    @endif

    <div class="panel">
        <h2 class="panel-title">Segments</h2>
        @if(empty($segs))
            <p class="muted">No elevated segments (BaselineStable or empty clip).</p>
        @else
            <div class="table-wrap">
                <table class="compare">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Start (s)</th>
                        <th>End (s)</th>
                        <th>Duration</th>
                        <th>Emotion</th>
                        <th>Peak</th>
                        <th>Returned</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($segs as $i => $s)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ number_format((float) ($s['start_s'] ?? 0), 2) }}</td>
                            <td>{{ number_format((float) ($s['end_s'] ?? 0), 2) }}</td>
                            <td>{{ number_format((float) ($s['duration_s'] ?? 0), 2) }}s</td>
                            <td>@if(!empty($s['emotion']))<span class="emo-chip emo-{{ strtolower($s['emotion']) }}">{{ $s['emotion'] }}</span>@else — @endif</td>
                            <td>{{ number_format((float) ($s['peak'] ?? 0), 3) }}</td>
                            <td>{{ !empty($s['returned_to_baseline']) ? 'yes' : 'no' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if(!empty($cal['warnings']))
            <p class="muted" style="margin-top:1rem;">Calibration notes: {{ implode(' ', $cal['warnings']) }}</p>
        @endif
    </div>

    <div class="panel">
        <h2 class="panel-title">JSON (appendix)</h2>
        <pre class="json">{{ json_encode($analysis->result_json, JSON_PRETTY_PRINT) }}</pre>
    </div>
</div>
@endsection
