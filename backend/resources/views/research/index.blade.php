@extends('layouts.public')

@section('title', 'Research — PTFEA')

@php
    $pct = fn ($v) => is_numeric($v) ? number_format((float) $v, 3) : '—';
    $pc = $metrics['synthetic_per_class'] ?? [];
@endphp

@section('content')
<div class="page wide">
    <p class="kicker">Paper companion</p>
    <h1 class="page-title">Baseline-relative temporal facial analysis</h1>
    <p class="lede">
        We do not claim to be the first personalized FER, temporal FER, or change detector.
        We claim a unified framework that jointly answers how much, how long, how stable,
        whether the face returned, and whether the shift is Transient, Persistent, or Recurrent
        — relative to an individual’s own normal.
    </p>

    <div class="panel">
        <h2 class="panel-title">Abstract (defensible wording)</h2>
        <p>
            Standard facial expression recognition classifies the current emotion.
            PTFEA calibrates a personal baseline from an initial Neutral/normal window,
            measures baseline-relative deviation over time, extracts duration, peak,
            stability, and return-to-baseline, then classifies the episode as Transient,
            Persistent, or Recurrent. A ResNet18 ImageNet backbone fine-tuned on public
            FER-2013 supplies expression features; the research contribution is the
            temporal taxonomy, not a new 7-class FER score.
        </p>
    </div>

    <div class="panel">
        <h2 class="panel-title">Pipeline</h2>
        <ol class="method-list">
            <li>Face crops (MediaPipe landmarker, or direct FER crops).</li>
            <li>Features: FER emotion logits (default) or landmark geometry.</li>
            <li>Personal baseline μ, σ from the leading calibration window (~8 s).</li>
            <li>Z-scored L2 deviation, smoothed; threshold τ from the baseline window.</li>
            <li>Segments: min duration, merge gaps, return lookahead.</li>
            <li>Rules: Transient (short + return), Persistent (long / no return), Recurrent (repeated leave-and-return).</li>
        </ol>
    </div>

    <div class="panel">
        <h2 class="panel-title">Results (this repository)</h2>
        <div class="stats">
            <div class="stat"><div class="k">Backbone</div><div class="v v-sm">{{ $metrics['dataset'] ?? 'FER-2013' }}</div></div>
            <div class="stat"><div class="k">Fine-tune val acc</div><div class="v">{{ $pct($metrics['fer_val_acc']) }}</div></div>
            <div class="stat"><div class="k">FER proto T/P/R</div><div class="v">{{ $pct($metrics['fer_proto_acc']) }}</div></div>
            <div class="stat"><div class="k">FER video T/P/R</div><div class="v">{{ $pct($metrics['fer_video_acc']) }}</div></div>
        </div>

        <h3 class="subh">Synthetic clip classification (rules, N={{ $metrics['synthetic_n'] ?? '—' }})</h3>
        <p class="muted">Accuracy {{ $pct($metrics['synthetic_acc']) }} · Macro-F1 {{ $pct($metrics['synthetic_f1']) }}</p>
        <div class="table-wrap">
            <table class="compare">
                <thead>
                <tr><th>Class</th><th>Precision</th><th>Recall</th><th>F1</th><th>Support</th></tr>
                </thead>
                <tbody>
                @forelse($pc as $lab => $d)
                    <tr>
                        <td>{{ $lab }}</td>
                        <td>{{ isset($d['precision']) ? number_format($d['precision'], 3) : '—' }}</td>
                        <td>{{ isset($d['recall']) ? number_format($d['recall'], 3) : '—' }}</td>
                        <td>{{ isset($d['f1']) ? number_format($d['f1'], 3) : '—' }}</td>
                        <td>{{ $d['support'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Run <code>scripts/evaluate_all.py</code> to populate tables.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <h3 class="subh">Personalization ablation</h3>
        <div class="table-wrap">
            <table class="compare">
                <thead><tr><th>Baseline mode</th><th>Accuracy</th></tr></thead>
                <tbody>
                <tr><td>personal (ours)</td><td>{{ $pct($metrics['personal_acc']) }}</td></tr>
                <tr><td>global_clip (ablation)</td><td>{{ $pct($metrics['global_clip_acc']) }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="muted" style="margin-top:1rem;">
            Rules macro-F1 {{ $pct($metrics['rules_f1']) }} vs RandomForest {{ $pct($metrics['ml_f1']) }} on held-out synthetic clips.
            Interpretable rules remain the default for the paper; ML is an optional backend.
        </p>
    </div>

    <div class="cta-band in-page">
        <div>
            <h2>Reproduce on a clip</h2>
            <p>Laravel calls the Python engine with FER logits and a personal baseline.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('analyze') }}">Open analyzer</a>
    </div>
</div>
@endsection
