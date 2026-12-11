@extends('layouts.public')

@section('title', 'PTFEA — Personalized Temporal Facial Expression Analysis')

@php
    use App\Support\ResearchMetrics as RM;
    $pct = fn ($v) => is_numeric($v) ? number_format(100 * (float) $v, 1) : null;
    $steps = [
        ['video', '01', 'Video in', 'Frames of one person over time. Upload a clip or use a built-in sample.', 'M4 6h11v12H4zM15 10l5-3v10l-5-3'],
        ['face', '02', 'Face track', 'MediaPipe FaceLandmarker finds one face and 478 landmarks per frame, with pose and jitter gates.', 'M12 3a7 8 0 1 0 0 16a7 8 0 1 0 0-16M9 10h.01M15 10h.01M9 15q3 2 6 0'],
        ['features', '03', 'Features', 'ImageNet ResNet18 fine-tuned on FER-2013 gives 7 emotion logits per face.', 'M5 20V10M10 20V4M15 20v-8M20 20v-5'],
        ['baseline', '04', 'Personal baseline', 'The calm opening window becomes this person’s own normal: mean μ and spread σ.', 'M3 15h18M3 11h18M6 13h.01M12 13h.01M18 13h.01'],
        ['deviation', '05', 'Deviation', 'Distance from that baseline, frame by frame. Above the threshold τ is an episode.', 'M3 17l4-4 3 3 5-8 6 6'],
        ['classify', '06', 'T / P / R', 'Magnitude, duration, stability and return-to-baseline decide the class.', 'M5 12l4 4L19 6'],
    ];
    $classes = [
        ['transient', 'Transient', 'Normal → Happy → Normal', 'A short burst that returns to this person’s own baseline.', 'K = 1 · returned', 'M0 30 L30 30 C38 30 40 6 50 6 C60 6 62 30 70 30 L120 30'],
        ['persistent', 'Persistent', 'Normal → Happy → Happy …', 'The change starts and stays away from baseline.', 'K = 1 · still elevated at end', 'M0 30 L35 30 C43 30 45 8 55 8 L120 8'],
        ['recurrent', 'Recurrent', 'Normal → Happy → Normal → Happy', 'Leaves baseline, comes back, then leaves again.', 'K ≥ 2 · with returns', 'M0 30 L22 30 C28 30 30 7 37 7 C44 7 46 30 52 30 L64 30 C70 30 72 9 79 9 C86 9 88 30 94 30 L120 30'],
    ];
@endphp

@section('content')
{{-- ============ HERO: live 3D pipeline ============ --}}
<section class="x-hero" id="top">
    <div class="x-hero-scene" id="heroScene" aria-label="Animated diagram of the PTFEA pipeline: a face is tracked, compared with its own baseline, and the change is classified."></div>
    <div class="x-hero-copy">
        <p class="x-kicker"><span class="pulse"></span> Research system · personal baseline · temporal typing</p>
        <h1>How did <span class="grad">this face</span> change against itself?</h1>
        <p class="x-lede">
            Ordinary emotion recognition labels one frame. PTFEA learns a person’s own calm face,
            then measures how far, how long and how steadily they moved away, whether they came back,
            and calls the change <b class="c-t">Transient</b>, <b class="c-p">Persistent</b> or <b class="c-r">Recurrent</b>.
        </p>
        <div class="x-cta">
            <a class="btn btn-primary" href="{{ route('analyze') }}">Analyze a video</a>
            <a class="btn btn-ghost" href="#how">See how it works</a>
        </div>
        <div class="x-switch" role="group" aria-label="Play a pattern in the 3D scene">
            <span>Play pattern:</span>
            <button type="button" data-hero-pattern="transient" class="on">Transient</button>
            <button type="button" data-hero-pattern="persistent">Persistent</button>
            <button type="button" data-hero-pattern="recurrent">Recurrent</button>
        </div>
    </div>
    <a class="x-scroll" href="#numbers" aria-label="Scroll down"><span></span></a>
</section>

{{-- ============ NUMBERS ============ --}}
<section class="x-numbers" id="numbers">
    <div class="x-num"><b data-count="{{ $pct($metrics['fer_test_acc'] ?? $metrics['fer_val_acc']) }}">{{ $pct($metrics['fer_test_acc'] ?? $metrics['fer_val_acc']) ?? '—' }}</b><i>%</i><span>FER-2013 test accuracy of the fine-tuned backbone</span></div>
    <div class="x-num"><b data-count="{{ $pct($metrics['real_fer_acc']) }}">{{ $pct($metrics['real_fer_acc']) ?? '—' }}</b><i>%</i><span>T/P/R accuracy on real faces (CREMA-D, {{ $metrics['real_n'] ?? 120 }} clips)</span></div>
    <div class="x-num"><b data-count="{{ $pct($metrics['real_global_acc']) }}">{{ $pct($metrics['real_global_acc']) ?? '—' }}</b><i>%</i><span>Same clips with a global baseline instead of a personal one</span></div>
    <div class="x-num"><b data-count="{{ $pct($metrics['synthetic_f1']) }}">{{ $pct($metrics['synthetic_f1']) ?? '—' }}</b><i>%</i><span>Macro-F1 on labeled synthetic temporal clips</span></div>
</section>

{{-- ============ HOW IT WORKS ============ --}}
<section class="x-section" id="how">
    <header class="x-head">
        <p class="x-kicker">How it works</p>
        <h2>Six steps from a video to a verdict</h2>
        <p>Click any step to watch that part of the pipeline in 3D.</p>
    </header>
    <div class="x-steps">
        @foreach($steps as [$key, $n, $title, $text, $icon])
            <button type="button" class="x-step reveal" data-open-scene data-focus="{{ $key }}" data-title="{{ $n }} · {{ $title }}" data-text="{{ $text }}">
                <span class="x-step-n">{{ $n }}</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                <strong>{{ $title }}</strong>
                <span class="x-step-t">{{ $text }}</span>
                <span class="x-play">Watch in 3D <em>▶</em></span>
            </button>
        @endforeach
    </div>
</section>

{{-- ============ CLASSES ============ --}}
<section class="x-section x-alt" id="classes">
    <header class="x-head">
        <p class="x-kicker">The taxonomy</p>
        <h2>Three kinds of change</h2>
        <p>Each card replays its pattern on the 3D face and timeline.</p>
    </header>
    <div class="x-classes">
        @foreach($classes as [$key, $name, $seq, $text, $rule, $path])
            <button type="button" class="x-class reveal cls-{{ $key }}" data-open-scene data-pattern="{{ $key }}" data-title="{{ $name }}" data-text="{{ $seq }} — {{ $text }}">
                <svg class="x-spark" viewBox="0 0 120 36" preserveAspectRatio="none" aria-hidden="true">
                    <line x1="0" y1="20" x2="120" y2="20" class="tau"/>
                    <path d="{{ $path }}" pathLength="1"/>
                </svg>
                <h3>{{ $name }}</h3>
                <p class="x-seq">{{ $seq }}</p>
                <p>{{ $text }}</p>
                <code>{{ $rule }}</code>
                <span class="x-play">Replay in 3D <em>▶</em></span>
            </button>
        @endforeach
    </div>
</section>

{{-- ============ GAP ============ --}}
<section class="x-section" id="gap">
    <header class="x-head">
        <p class="x-kicker">Why it is different</p>
        <h2>Existing work vs PTFEA</h2>
        <p>Personalized FER, temporal FER and change detection exist separately. PTFEA joins them into one baseline-relative analysis.</p>
    </header>
    <div class="x-compare reveal">
        @foreach([
            ['Detect the current emotion', 'Current features measured against a personal baseline'],
            ['Detect that emotion changed', 'Deviation from this person’s own normal'],
            ['Temporal duration', 'Duration plus persistence and stability'],
            ['Personalized FER for better labels', 'Personal-baseline behaviour typing'],
            ['Emotion transitions', 'Transient / Persistent / Recurrent'],
            ['Stops at emotion or change', 'Change → duration → persistence → return to baseline'],
        ] as [$old, $new])
            <div class="x-row"><span class="old">{{ $old }}</span><span class="arrow">→</span><span class="new">{{ $new }}</span></div>
        @endforeach
    </div>
</section>

{{-- ============ RESULTS ============ --}}
<section class="x-section x-alt" id="results">
    <header class="x-head">
        <p class="x-kicker">Evidence</p>
        <h2>What the experiments show</h2>
        <p>Read from <code>experiments/</code> on this machine. Real-face numbers are lower than synthetic ones, and both are shown.</p>
    </header>
    <div class="x-results reveal">
        @php
            $rows = array_filter([
                ['Personal baseline, real faces (FER)', $metrics['real_fer_acc']],
                ['Personal baseline, real faces (landmarks)', $metrics['real_lmk_acc']],
                ['Tuned for talking faces (FER)', $metrics['tuned_fer_acc']],
                ['Learned T/P/R head, unseen actors', $metrics['learned_acc']],
                ['Global baseline, real faces', $metrics['real_global_acc']],
            ], fn ($r) => is_numeric($r[1]));
        @endphp
        <div class="x-bars" role="img" aria-label="T/P/R accuracy on real CREMA-D faces by method">
            <h3>T/P/R accuracy on real faces <small>CREMA-D, 4 classes (chance = 25%)</small></h3>
            @foreach($rows as [$label, $v])
                <div class="x-bar {{ str_contains($label, 'Global') ? 'is-global' : '' }}" title="{{ $label }}: {{ $pct($v) }}%">
                    <span class="l">{{ $label }}</span>
                    <span class="track"><span class="fill" style="--w: {{ 100 * $v }}%"></span><span class="chance"></span></span>
                    <span class="v">{{ $pct($v) }}%</span>
                </div>
            @endforeach
        </div>
        <div class="x-facts">
            <div><b>{{ $pct($metrics['fer_test_acc']) ?? '—' }}%</b><span>FER-2013 test accuracy (v2, up from {{ $pct($metrics['fer_prev_test_acc']) ?? '—' }}%)</span></div>
            <div><b>{{ $pct($metrics['personal_acc']) ?? '—' }}% vs {{ $pct($metrics['global_clip_acc']) ?? '—' }}%</b><span>Personal vs global baseline on controlled FER clips</span></div>
            <div><b>{{ $pct($metrics['ml_f1']) ?? '—' }}%</b><span>Held-out macro-F1 of the ML classifier (rules: {{ $pct($metrics['rules_f1']) ?? '—' }}%)</span></div>
        </div>
    </div>
</section>

<section class="x-final">
    <div class="x-final-in reveal">
        <h2>Try it on a real clip</h2>
        <p>Upload a single-face video, or run a built-in Transient, Persistent or Recurrent sample.</p>
        <div class="x-cta"><a class="btn btn-primary" href="{{ route('analyze') }}">Open the analyzer</a><a class="btn btn-ghost" href="{{ route('research') }}">Research page</a></div>
    </div>
</section>

{{-- ============ 3D modal for cards ============ --}}
<dialog class="x-modal" id="sceneModal" aria-labelledby="sceneModalTitle">
    <div class="x-modal-head">
        <div>
            <h3 id="sceneModalTitle"></h3>
            <p id="sceneModalText"></p>
        </div>
        <div class="x-modal-tools">
            <button type="button" data-modal-pattern="transient">Transient</button>
            <button type="button" data-modal-pattern="persistent">Persistent</button>
            <button type="button" data-modal-pattern="recurrent">Recurrent</button>
            <button type="button" class="x-close" data-close aria-label="Close">✕</button>
        </div>
    </div>
    <div class="x-modal-scene" id="modalScene"></div>
</dialog>
@endsection

@push('scripts')
<script type="module" src="{{ asset('js/landing.js') }}"></script>
@endpush
