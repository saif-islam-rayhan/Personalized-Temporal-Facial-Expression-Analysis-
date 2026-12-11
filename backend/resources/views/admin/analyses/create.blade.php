@extends('layouts.admin')

@section('title', 'New analysis')
@section('heading', 'New analysis')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.analyses.index') }}">Analyses</a> / New @endsection

@section('content')
@php $def = \App\Support\AppSettings::all(); $bsDef = rtrim(rtrim(number_format($def['default_baseline_seconds'], 1), '0'), '.'); @endphp
@php $mode = $mode ?? 'upload'; @endphp
<div class="mode-tabs" role="tablist" aria-label="Input">
    <button type="button" role="tab" data-mode="upload" aria-selected="{{ $mode === 'upload' ? 'true' : 'false' }}"><x-icon name="upload" :size="17"/> Upload a video</button>
    <button type="button" role="tab" data-mode="live" aria-selected="{{ $mode === 'live' ? 'true' : 'false' }}"><x-icon name="camera" :size="17"/> Live camera <span class="rt">real time</span></button>
</div>

<div data-mode-panel="live" @if($mode !== 'live') hidden @endif>
    @include('admin.analyses.partials.live')
</div>

<div class="a-grid g-main" data-mode-panel="upload" @if($mode !== 'upload') hidden @endif>
    <section class="a-card">
        <div class="a-card-h"><div><h2>Upload a video</h2><p>One face, front-facing. Start with a few calm seconds: that window becomes the personal baseline.</p></div></div>
        <form method="POST" action="{{ route('admin.analyses.store') }}" enctype="multipart/form-data" data-busy="Uploading and analyzing…">
            @csrf
            <label class="drop">
                <input type="file" name="video" accept="video/*" required>
                <x-icon name="upload" :size="34"/>
                <strong>Drop a video here, or click to choose</strong>
                <small class="muted">MP4, MOV, WEBM or AVI, up to {{ \App\Support\AppSettings::uploadLimitMb() }} MB</small>
                <span class="fname"></span>
                <video muted playsinline controls></video>
            </label>

            <div class="a-grid g-2" style="margin-top:1.2rem;">
                <div class="a-field">
                    <label>Feature backend</label>
                    <div class="a-seg">
                        <label><input type="radio" name="feature_backend" value="fer" @checked($def['default_backend'] === 'fer')><span>FER ResNet18</span></label>
                        <label><input type="radio" name="feature_backend" value="landmarks" @checked($def['default_backend'] === 'landmarks')><span>Landmarks</span></label>
                    </div>
                    <small>FER uses the fine-tuned emotion network; landmarks use face geometry only.</small>
                </div>
                <div class="a-field">
                    <label>Baseline mode</label>
                    <div class="a-seg">
                        <label><input type="radio" name="baseline_mode" value="personal" checked><span>Personal</span></label>
                        <label><input type="radio" name="baseline_mode" value="global_clip"><span>Global (ablation)</span></label>
                    </div>
                    <small>Personal is the method. Global is only for comparison.</small>
                </div>
                <div class="a-field">
                    <label for="bs">Baseline window: <output id="bsOut">{{ $bsDef }}</output>s</label>
                    <input id="bs" type="range" name="baseline_seconds" min="3" max="30" step="0.5" value="{{ $bsDef }}" oninput="bsOut.value=this.value" style="accent-color:var(--a-teal)">
                    <small>How many opening seconds are calm.</small>
                </div>
                <div class="a-field">
                    <label for="smooth">Smoothing</label>
                    <select id="smooth" name="smooth"><option value="moving_average" @selected($def['default_smooth'] === 'moving_average')>Moving average</option><option value="median" @selected($def['default_smooth'] === 'median')>Median</option></select>
                </div>
            </div>
            <div class="a-field"><label for="notes">Notes (optional)</label><textarea id="notes" name="notes" placeholder="Context for this recording"></textarea></div>
            <button class="btn btn-primary" type="submit"><x-icon name="play" :size="16"/> Run analysis</button>
        </form>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Or run a built-in clip</h2><p>Known answers, useful to check the engine.</p></div></div>
        <div class="sample-grid">
            @foreach([
                ['transient', 'Transient', 'Synthetic FER clip', '#338ced'],
                ['persistent', 'Persistent', 'Synthetic FER clip', '#e76624'],
                ['recurrent', 'Recurrent', 'Synthetic FER clip', '#00a888'],
                ['real_transient', 'Transient', 'Real face · CREMA-D', '#338ced'],
                ['real_persistent', 'Persistent', 'Real face · CREMA-D', '#e76624'],
                ['real_recurrent', 'Recurrent', 'Real face · CREMA-D', '#00a888'],
            ] as [$k, $label, $sub, $c])
                <form method="POST" action="{{ route('admin.analyses.sample', $k) }}" data-busy="Running the {{ strtolower($label) }} sample…">
                    @csrf
                    <button class="sample-card" type="submit" style="--c: {{ $c }}"><span class="kind">{{ $label }}</span><small>{{ $sub }}</small></button>
                </form>
            @endforeach
        </div>
        <div class="a-alert info" style="margin-top:1rem;"><x-icon name="clock"/><div>Each run takes about 10–60 seconds on this laptop. Keep the tab open.</div></div>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/live.js') }}" defer></script>
@endpush
