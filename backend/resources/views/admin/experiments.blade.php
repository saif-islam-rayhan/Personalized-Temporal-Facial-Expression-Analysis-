@extends('layouts.admin')

@section('title', 'Experiments')
@section('heading', 'Experiments')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / Research @endsection

@php
    $pct = fn ($v, $d = 1) => is_numeric($v) ? number_format(100 * (float) $v, $d).'%' : '—';
    $classes = ['Transient', 'Persistent', 'Recurrent', 'BaselineStable'];
    $ramp = ['#13283a', '#0e3d7e', '#1757ac', '#2370cd', '#338ced', '#6aabf1', '#9dc8f7'];
    $cell = function ($v, $rowSum) use ($ramp) {
        $f = $rowSum ? $v / $rowSum : 0;
        $i = (int) min(count($ramp) - 1, round($f * (count($ramp) - 1)));
        return ['bg' => $ramp[$i], 'fg' => $i >= 5 ? '#07131f' : '#e8f2f7', 'f' => $f];
    };
    $hist = $metrics['fer_history'] ?? [];
    $ferChart = [
        'x' => collect($hist)->pluck('epoch'), 'xLabel' => 'Epoch', 'pct' => true, 'min' => 0.2, 'max' => 0.8,
        'series' => [
            ['name' => 'Train', 'color' => '#338ced', 'values' => collect($hist)->pluck('train_acc')],
            ['name' => 'Validation', 'color' => '#e76624', 'values' => collect($hist)->pluck('val_acc')],
        ],
    ];
    $learnedBest = $learned['runs'][$learned['best'] ?? ''] ?? null;
    $learnedV3 = $learnedV3 ?? [];
    $ferV3 = $ferV3 ?? [];
    $v3Best = $learnedV3['runs'][$learnedV3['best'] ?? ''] ?? null;
    // "ExtraTrees | fer + landmarks" -> ['ExtraTrees', 'FER + landmarks']
    $method = function (string $name) {
        [$model, $feat] = array_pad(array_map('trim', explode('|', $name, 2)), 2, '');
        $feat = str_replace(['fer (deviation + emotion-rise)', 'fer + landmarks'], ['FER', 'FER + landmarks'], $feat);
        return [$model, $feat];
    };
    $matrices = array_filter([
        'FER + personal baseline (default)' => $real['fer']['tpr']['confusion_matrix'] ?? null,
        'FER, talking-face config' => $tuned['fer']['tpr']['confusion_matrix'] ?? null,
        'Learned head, FER v2 · '.implode(', ', $method($learned['best'] ?? '')) => $learnedBest['confusion_matrix'] ?? null,
        'Learned head, FER v3 · '.implode(', ', $method($learnedV3['best'] ?? '')) => $v3Best['confusion_matrix'] ?? null,
    ]);
@endphp

@section('content')
<div class="a-grid g-4">
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="cpu"/> FER-2013 test</div><div class="kpi-v">{{ $pct($metrics['fer_test_acc']) }}</div><div class="kpi-s">macro-F1 {{ $pct($metrics['fer_test_f1']) }} · was {{ $pct($metrics['fer_prev_test_acc']) }}</div></div>
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="users"/> Real faces, rules</div><div class="kpi-v">{{ $pct($metrics['tuned_fer_acc'] ?? $metrics['real_fer_acc']) }}</div><div class="kpi-s">{{ $metrics['tuned_fer_acc'] !== null ? 'talking-face config' : 'default config' }} · {{ $metrics['real_n'] ?? 120 }} clips</div></div>
    @if($v3Best)
        <div class="a-card kpi"><div class="kpi-k"><x-icon name="zap"/> Learned head · FER v3</div><div class="kpi-v">{{ $pct($v3Best['accuracy']) }}</div><div class="kpi-s">leave-one-actor-out · was {{ $pct($metrics['learned_acc']) }} on FER v2</div></div>
    @else
        <div class="a-card kpi"><div class="kpi-k"><x-icon name="zap"/> Learned head</div><div class="kpi-v">{{ $pct($metrics['learned_acc']) }}</div><div class="kpi-s">{{ $metrics['learned_acc'] !== null ? 'leave-one-actor-out, macro-F1 '.$pct($metrics['learned_f1']) : 'not trained yet' }}</div></div>
    @endif
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="globe"/> Global baseline</div><div class="kpi-v">{{ $pct($metrics['real_global_acc']) }}</div><div class="kpi-s">same real clips, no personalization</div></div>
</div>

<div class="a-grid g-main">
    <section class="a-card">
        <div class="a-card-h">
            <div><h2>FER backbone training</h2><p>ResNet18 (ImageNet) fine-tuned on FER-2013, accuracy per epoch</p></div>
            <div class="legend"><span><i class="sw" style="background:#338ced"></i>Train</span><span><i class="sw" style="background:#e76624"></i>Validation</span></div>
        </div>
        @if($hist)
            <div class="chart" data-chart="line" data-h="260" data-label="FER training accuracy by epoch" data-values="{{ json_encode($ferChart) }}"></div>
        @else
            <div class="a-empty"><p>No training history found in experiments/fer_finetune_v2/metrics.json.</p></div>
        @endif
        @if($ferV3)
            @php
                $v3rows = [
                    ['FER-2013 test (flip TTA)', $ferV3['pretrained_fer_test']['accuracy'] ?? null, $ferV3['fer_test']['accuracy'] ?? null],
                    ['CREMA-D video frames, held-out actors', $ferV3['pretrained_cremad_val']['accuracy'] ?? null, $ferV3['cremad_val']['accuracy'] ?? null],
                    ['Real-face T/P/R, learned head', $metrics['learned_acc'], $v3Best['accuracy'] ?? null],
                ];
            @endphp
            <div class="v3-box">
                <h3>FER v3: domain adaptation to video faces</h3>
                <p class="muted">v2 fine-tuned again on FER-2013 plus {{ number_format($ferV3['n']['cremad_train'] ?? 0) }} CREMA-D video crops (actors {{ $ferV3['actors']['train'][0] ?? '' }}–{{ $ferV3['actors']['val'][1] ?? '' }}). The 12 benchmark actors were never used.</p>
                <table class="a-table v3-table">
                    <thead><tr><th>Measure</th><th class="num">FER v2</th><th class="num">FER v3</th><th class="num">Change</th></tr></thead>
                    <tbody>
                    @foreach($v3rows as [$label, $a, $b])
                        <tr><td>{{ $label }}</td><td class="num">{{ $pct($a) }}</td><td class="num"><strong>{{ $pct($b) }}</strong></td>
                            <td class="num">@if(is_numeric($a) && is_numeric($b))<span class="delta {{ $b - $a >= 0.005 ? 'up' : ($b - $a <= -0.005 ? 'down' : 'flat') }}">{{ $b - $a >= 0 ? '+' : '−' }}{{ number_format(abs($b - $a) * 100, 1) }} pt</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="muted" style="font-size:.76rem;margin:.6rem 0 0;">Checkpoint <code>models/fer/resnet18_fer_v3.pt</code>, not yet the web app's default model.</p>
            </div>
        @endif
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Real-face benchmark</h2><p>CREMA-D, same-actor T/P/R clips (4 classes)</p></div></div>
        <div class="a-table-wrap">
            <table class="a-table">
                <thead><tr><th>Method</th><th class="num">Acc</th><th class="num">Macro-F1</th></tr></thead>
                <tbody>
                @foreach(['fer' => 'FER', 'landmarks' => 'Landmarks', 'fer:global_clip' => 'FER, global baseline'] as $k => $label)
                    @if(isset($real[$k]))<tr><td>{{ $label }} <span class="tag">default</span></td><td class="num">{{ $pct($real[$k]['tpr']['accuracy']) }}</td><td class="num">{{ $pct($real[$k]['tpr']['macro_f1']) }}</td></tr>@endif
                    @if(isset($tuned[$k]))<tr><td>{{ $label }} <span class="tag">talking-face</span></td><td class="num">{{ $pct($tuned[$k]['tpr']['accuracy']) }}</td><td class="num">{{ $pct($tuned[$k]['tpr']['macro_f1']) }}</td></tr>@endif
                @endforeach
                @php $runNames = array_unique(array_merge(array_keys($learned['runs'] ?? []), array_keys($learnedV3['runs'] ?? []))); @endphp
                @if($runNames)
                    <tr class="grp"><td>Learned head · accuracy</td><td class="num">FER v2</td><td class="num">FER v3</td></tr>
                    @foreach($runNames as $name)
                        @php
                            [$model, $feat] = $method($name);
                            $r2 = $learned['runs'][$name] ?? null; $r3 = $learnedV3['runs'][$name] ?? null;
                            $best2 = $name === ($learned['best'] ?? null); $best3 = $name === ($learnedV3['best'] ?? null);
                        @endphp
                        <tr @class(['is-best' => $best3])>
                            <td>{{ $model }} <span class="tag">{{ $feat }}</span></td>
                            <td class="num" @if($r2) title="macro-F1 {{ $pct($r2['macro_f1']) }}" @endif>{{ $r2 ? $pct($r2['accuracy']) : '—' }}@if($best2)<span class="best-dot" title="best on FER v2"></span>@endif</td>
                            <td class="num" @if($r3) title="macro-F1 {{ $pct($r3['macro_f1']) }}" @endif><b>{{ $r3 ? $pct($r3['accuracy']) : '—' }}</b>@if($best3)<span class="best-dot" title="best on FER v3"></span>@endif</td>
                        </tr>
                    @endforeach
                @endif
                </tbody>
            </table>
        </div>
        <p class="muted" style="font-size:.78rem;margin:.8rem 0 0;">Learned rows show accuracy (hover for macro-F1); the dot marks the best model per backbone. Every number is on an actor the model never saw. The best row was picked on the same folds, so it is slightly optimistic. FER v3 was fine-tuned on other CREMA-D actors (1013–1091), never on the 12 benchmark actors.</p>
    </section>
</div>

@if($matrices)
<section class="a-card">
    <div class="a-card-h">
        <div><h2>Confusion matrices</h2><p>Rows = true class, columns = predicted. Shade = share of the row; outlined cells are correct.</p></div>
        <div class="legend"><span>0%</span>@foreach($ramp as $c)<i class="sw" style="background:{{ $c }};border-radius:2px"></i>@endforeach<span>100% of row</span></div>
    </div>
    <div class="a-grid {{ count($matrices) > 3 ? 'g-2' : 'g-3' }}">
        @foreach($matrices as $title => $m)
            <div style="overflow-x:auto;">
                <h3 style="font-size:.9rem;margin:0 0 .6rem;">{{ $title }}</h3>
                <table class="cm">
                    <thead><tr><th></th>@foreach($classes as $c)<th>{{ $c === 'BaselineStable' ? 'Stable' : substr($c, 0, 5) }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($m as $i => $row)
                        @php $sum = array_sum($row); @endphp
                        <tr>
                            <th class="rowh">{{ $classes[$i] === 'BaselineStable' ? 'Stable' : $classes[$i] }}</th>
                            @foreach($row as $j => $v)
                                @php $c = $cell($v, $sum); @endphp
                                <td class="{{ $i === $j ? 'diag' : '' }}" style="background: {{ $c['bg'] }}; color: {{ $c['fg'] }}" title="{{ $classes[$i] }} → {{ $classes[$j] }}: {{ $v }} of {{ $sum }} ({{ round(100 * $c['f']) }}%)">{{ $v }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
</section>
@endif

<div class="a-grid g-2">
    @php $paRun = $v3Best ?: $learnedBest; $paName = $v3Best ? implode(', ', $method($learnedV3['best'])).' on FER v3' : ($learned['best'] ?? ''); @endphp
    @if($paRun)
    <section class="a-card">
        <div class="a-card-h"><div><h2>Learned head, per actor</h2><p>{{ $paName }} · accuracy on each held-out actor</p></div></div>
        <div class="hbars">
            @foreach($paRun['per_actor_accuracy'] ?? [] as $actor => $acc)
                <div class="hbar" title="Actor {{ $actor }}: {{ $pct($acc, 0) }}">
                    <span class="l">Actor {{ $actor }}</span>
                    <span class="t"><span class="f" style="width: {{ 100 * $acc }}%; background: #338ced"></span></span>
                    <span class="v">{{ $pct($acc, 0) }}</span>
                </div>
            @endforeach
        </div>
    </section>
    @endif

    <section class="a-card">
        <div class="a-card-h"><div><h2>Result files</h2><p>Written by the Python scripts in the repository</p></div></div>
        <ul class="checks">
            @foreach($reports as $r)
                <li class="{{ $r['exists'] ? 'ok' : 'bad' }}"><x-icon :name="$r['exists'] ? 'check' : 'x'"/><span>{{ $r['label'] }}</span><code>{{ $r['exists'] ? date('M j H:i', $r['mtime']) : 'missing' }}</code></li>
            @endforeach
        </ul>
        <p class="muted" style="font-size:.78rem;margin:1rem 0 0;">Disclosure: CREMA-D takes are acted and concatenated per actor. This is a controlled benchmark, not spontaneous emotion.</p>
    </section>
</div>
@endsection
