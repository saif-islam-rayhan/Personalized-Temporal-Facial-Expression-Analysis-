@extends('layouts.admin')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@php
    use App\Support\ResearchMetrics as RM;
    use App\Support\SystemHealth as SH;
    $pct = fn ($v, $d = 1) => is_numeric($v) ? number_format(100 * (float) $v, $d).'%' : '—';
    $delta = $week - $prevWeek; // absolute: a percentage on tiny counts reads as noise (650%)
    $totals = $daily->map(fn ($d) => $d['done'] + $d['failed'])->all();
    $maxT = max(1, ...$totals);
    $spark = collect($totals)->map(fn ($v, $i) => round($i * (100 / max(1, count($totals) - 1)), 1).','.round(30 - ($v / $maxT) * 26, 1))->implode(' L');
    $hour = now()->hour;
    $greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $classMax = max(1, $byClass->max());
    $okChecks = collect($health)->where('ok', true)->count();
    $dailyChart = [
        'labels' => $daily->pluck('date'),
        'series' => [
            ['name' => 'Completed', 'color' => '#0aac23', 'values' => $daily->pluck('done')],
            ['name' => 'Failed / other', 'color' => '#dc3c3d', 'values' => $daily->pluck('failed')],
        ],
    ];
@endphp

@section('actions')
    <a class="btn btn-primary btn-sm" href="{{ route('admin.analyses.create') }}"><x-icon name="plus" :size="16"/><span>New analysis</span></a>
@endsection

@section('content')
{{-- banner with live 3D pipeline --}}
<section class="a-card a-banner reveal-up">
    <div class="a-banner-copy">
        <span class="a-hello">{{ $greet }}, {{ auth()->user()->name }}</span>
        <h2>{{ $total }} {{ Str::plural('analysis', $total) }}, {{ $week }} this week</h2>
        <p>Run a built-in clip to check the engine end to end, or upload a new video.</p>
        <div class="a-quick">
            @foreach(['transient' => '#338ced', 'persistent' => '#e76624', 'recurrent' => '#00a888'] as $k => $c)
                <form method="POST" action="{{ route('admin.analyses.sample', $k) }}" data-busy="Running the {{ $k }} sample…">
                    @csrf
                    <button class="btn btn-soft btn-sm" type="submit"><span class="sw" style="background: {{ $c }}"></span> Run {{ ucfirst($k) }}</button>
                </form>
            @endforeach
            <a class="btn btn-soft btn-sm" href="{{ route('admin.analyses.compare') }}"><x-icon name="compare" :size="16"/> Compare</a>
        </div>
    </div>
    <div class="a-banner-scene" data-ptfea-scene data-layout="banner" aria-label="Animated face and deviation timeline"></div>
</section>

{{-- KPIs --}}
<div class="a-grid g-4">
    <div class="a-card kpi reveal-up">
        <div class="kpi-k"><x-icon name="analyses"/> Total runs</div>
        <div class="kpi-v" data-count="{{ $total }}">{{ $total }}</div>
        <div class="kpi-s">
            <span class="delta {{ $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat') }}">{{ $delta > 0 ? '▲ +' : ($delta < 0 ? '▼ ' : '• ') }}{{ $delta }}</span> {{ $week }} this week · {{ $prevWeek }} the week before
        </div>
        <svg class="kpi-spark" viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true">
            <path class="area" d="M0,32 L{{ $spark }} L100,32 Z"/><path d="M{{ $spark }}"/>
        </svg>
    </div>
    <div class="a-card kpi reveal-up">
        <div class="kpi-k"><x-icon name="check"/> Success rate</div>
        <div class="kpi-v">{{ $pct($successRate, 0) }}</div>
        <div class="kpi-s">{{ $done }} done · {{ $failed }} failed{{ $running ? ' · '.$running.' running' : '' }}</div>
        <div class="meter" role="img" aria-label="Success rate {{ $pct($successRate, 0) }}"><span style="width: {{ 100 * ($successRate ?? 0) }}%"></span></div>
    </div>
    <div class="a-card kpi reveal-up">
        <div class="kpi-k"><x-icon name="clock"/> Avg runtime</div>
        @if($avgMs)
            <div class="kpi-v">{{ number_format($avgMs / 1000, 1) }}s</div>
            <div class="kpi-s">per completed clip, end to end</div>
        @else
            <div class="kpi-v is-empty">Not timed yet</div>
            <div class="kpi-s">Every new run records its runtime.</div>
        @endif
    </div>
    <div class="a-card kpi reveal-up">
        <div class="kpi-k"><x-icon name="flask"/> Real-face T/P/R</div>
        <div class="kpi-v">{{ $pct($metrics['learned_v3_acc'] ?? $metrics['learned_acc'] ?? $metrics['tuned_fer_acc'] ?? $metrics['real_fer_acc']) }}</div>
        <div class="kpi-s">
            @if($metrics['learned_v3_acc'] !== null) learned head on FER v3, unseen actors
            @elseif($metrics['learned_acc'] !== null) learned head, unseen actors
            @elseif($metrics['tuned_fer_acc'] !== null) tuned FER config, CREMA-D
            @else FER + personal baseline, CREMA-D @endif
            · global {{ $pct($metrics['real_global_acc']) }}
        </div>
    </div>
</div>

<div class="a-grid g-main">
    <section class="a-card">
        <div class="a-card-h">
            <div><h2>Runs per day</h2><p>Last 14 days, by outcome</p></div>
            <div class="legend"><span><i class="sw" style="background:#0aac23"></i>Completed</span><span><i class="sw" style="background:#dc3c3d"></i>Failed / other</span></div>
        </div>
        <div class="chart" data-chart="stack" data-h="250" data-label="Analyses per day, last 14 days"
             data-values="{{ json_encode($dailyChart) }}"></div>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Class distribution</h2><p>Completed analyses</p></div><a class="a-link" href="{{ route('admin.analyses.index', ['status' => 'done']) }}">View</a></div>
        <div class="hbars">
            @foreach($byClass as $cls => $n)
                <a class="hbar" href="{{ route('admin.analyses.index', ['class' => $cls]) }}" title="{{ $cls }}: {{ $n }}">
                    <span class="l"><i class="sw" style="background: {{ RM::classColor($cls) }}"></i>{{ $cls === 'BaselineStable' ? 'Stable' : $cls }}</span>
                    <span class="t"><span class="f" style="width: {{ 100 * $n / $classMax }}%; background: {{ RM::classColor($cls) }}"></span></span>
                    <span class="v">{{ $n }}</span>
                </a>
            @endforeach
        </div>
        <hr style="border:0;border-top:1px solid var(--a-line);margin:1.2rem 0;">
        <div class="a-card-h" style="margin-bottom:.6rem;"><div><h2>Feature backend</h2></div></div>
        @php $bt = max(1, $byBackend->sum()); @endphp
        <div class="hbars">
            @foreach(['fer' => 'FER ResNet18', 'landmarks' => 'Landmarks'] as $k => $label)
                <div class="hbar"><span class="l">{{ $label }}</span><span class="t"><span class="f" style="width: {{ 100 * ($byBackend[$k] ?? 0) / $bt }}%; background: #338ced"></span></span><span class="v">{{ $byBackend[$k] ?? 0 }}</span></div>
            @endforeach
        </div>
    </section>
</div>

<div class="a-grid g-main">
    <section class="a-card">
        <div class="a-card-h"><div><h2>Recent analyses</h2><p>Latest runs from every source</p></div><a class="a-link" href="{{ route('admin.analyses.index') }}">All analyses <x-icon name="chevron-right" :size="14"/></a></div>
        @if($recent->isEmpty())
            <div class="a-empty"><x-icon name="film" :size="32"/><p>No analyses yet. Run a sample above to start.</p></div>
        @else
            <div class="a-table-wrap">
                <table class="a-table">
                    <thead><tr><th>File</th><th>Class</th><th>Status</th><th class="num">K</th><th>When</th></tr></thead>
                    <tbody>
                    @foreach($recent as $row)
                        <tr>
                            <td><a class="file" href="{{ route('admin.analyses.show', $row->uuid) }}">{{ $row->original_filename }}</a><span class="sub">{{ $row->feature_backend ?? 'fer' }} · {{ $row->source ?? 'upload' }}</span></td>
                            <td>@include('admin.partials.class-chip', ['class' => $row->clip_class])</td>
                            <td>@include('admin.partials.status', ['status' => $row->status])</td>
                            <td class="num">{{ $row->segment_count ?? '—' }}</td>
                            <td class="muted" title="{{ $row->created_at }}">{{ $row->created_at?->diffForHumans(short: true) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Activity</h2><p>What admins did recently</p></div><a class="a-link" href="{{ route('admin.activity') }}">Log</a></div>
        @if($activity->isEmpty())
            <div class="a-empty"><x-icon name="activity" :size="28"/><p>Actions you take will appear here.</p></div>
        @else
            <ul class="feed">
                @foreach($activity as $log)
                    <li>
                        <span class="dot {{ str_contains($log->action, 'delete') ? 'del' : ($log->action === 'login' ? 'login' : '') }}"><x-icon :name="str_contains($log->action, 'delete') ? 'trash' : ($log->action === 'login' ? 'shield' : (str_contains($log->action, 'user') ? 'users' : 'zap'))" :size="15"/></span>
                        <div>{{ $log->description }}<time title="{{ $log->created_at }}">{{ $log->user?->name ?? 'System' }} · {{ $log->created_at?->diffForHumans() }}</time></div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

<div class="a-grid g-2">
    <section class="a-card">
        <div class="a-card-h"><div><h2>Research snapshot</h2><p>T/P/R accuracy on real CREMA-D faces (chance 25%)</p></div><a class="a-link" href="{{ route('admin.experiments') }}">Experiments</a></div>
        <div class="hbars">
            @foreach(array_filter([
                'Learned head · FER v3' => $metrics['learned_v3_acc'] ?? null,
                'Learned head · FER v2' => $metrics['learned_acc'],
                'Tuned FER' => $metrics['tuned_fer_acc'],
                'FER + personal' => $metrics['real_fer_acc'],
                'Landmarks' => $metrics['real_lmk_acc'],
                'Global baseline' => $metrics['real_global_acc'],
            ], fn ($v) => $v !== null) as $label => $v)
                <div class="hbar" title="{{ $label }}: {{ $pct($v) }}">
                    <span class="l">{{ $label }}</span>
                    <span class="t"><span class="f" style="width: {{ 100 * $v }}%; background: {{ $label === 'Global baseline' ? '#8fa3b8' : '#2ec4b6' }}"></span><span style="position:absolute;left:25%;top:-3px;bottom:-3px;width:2px;background:#e7d7b8;opacity:.5"></span></span>
                    <span class="v">{{ $pct($v, 0) }}</span>
                </div>
            @endforeach
        </div>
        <p class="muted" style="font-size:.8rem;margin:1rem 0 0;">FER-2013 backbone test accuracy {{ $pct($metrics['fer_test_acc']) }} (previous model {{ $pct($metrics['fer_prev_test_acc']) }}).</p>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>System health</h2><p>{{ $okChecks }}/{{ count($health) }} checks passing</p></div><a class="a-link" href="{{ route('admin.settings', 'system') }}">Settings</a></div>
        <ul class="checks">
            @foreach($health as $c)
                <li class="{{ $c['ok'] ? 'ok' : 'bad' }}"><x-icon :name="$c['ok'] ? 'check' : 'x'"/><span>{{ $c['label'] }}</span><code title="{{ $c['detail'] }}">{{ $c['detail'] }}</code></li>
            @endforeach
        </ul>
        @if($res['ram_total'])
            @php $ramUsed = 1 - $res['ram_available'] / $res['ram_total']; @endphp
            <div style="margin-top:1rem;font-size:.82rem;" class="muted">RAM in use {{ $pct($ramUsed, 0) }} · {{ SH::bytes($res['ram_available']) }} free of {{ SH::bytes($res['ram_total']) }}</div>
            <div class="meter"><span style="width: {{ 100 * $ramUsed }}%; background: {{ $ramUsed > .85 ? '#dc3c3d' : ($ramUsed > .7 ? '#fbb315' : '#0aac23') }}"></span></div>
        @endif
    </section>
</div>
@endsection
