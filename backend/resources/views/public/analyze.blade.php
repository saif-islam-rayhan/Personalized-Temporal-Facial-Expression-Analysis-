@extends('layouts.public')

@section('title', 'Analyze — PTFEA')

@section('content')
@php $def = \App\Support\AppSettings::all(); $bsDef = rtrim(rtrim(number_format($def['default_baseline_seconds'], 1), '0'), '.'); @endphp
<div class="page wide">
    <p class="kicker">Live demo</p>
    <h1 class="page-title">Analyze a face video</h1>
    <p class="lede">Default: ImageNet ResNet18 fine-tuned on FER-2013, personal baseline from the first calm seconds, then Transient / Persistent / Recurrent.</p>

    @if(session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif

    @unless($def['public_uploads'])
        <div class="flash err" role="status"><strong>The public demo is paused.</strong> Uploads and sample runs are switched off for now.@if($brand['email'] ?? null) Questions: <a href="mailto:{{ $brand['email'] }}">{{ $brand['email'] }}</a>.@endif You can still browse earlier results and the <a href="{{ route('research') }}">research page</a>.</div>
    @endunless

    <div @class(['split', 'is-paused' => ! $def['public_uploads']]) @unless($def['public_uploads']) aria-disabled="true" inert @endunless>
        <div class="panel">
            <h2 class="panel-title">Upload</h2>
            <form method="POST" action="{{ route('analyses.store') }}" enctype="multipart/form-data">
                @csrf
                <label>Video file</label>
                <input type="file" name="video" accept="video/*" required>
                <label>Feature backend</label>
                <select name="feature_backend">
                    <option value="fer" @selected($def['default_backend'] === 'fer')>FER ResNet (ImageNet → FER-2013)</option>
                    <option value="landmarks" @selected($def['default_backend'] === 'landmarks')>Landmarks geometry</option>
                </select>
                <label>Baseline mode</label>
                <select name="baseline_mode">
                    <option value="personal" selected>personal (subject’s own normal)</option>
                    <option value="global_clip">global_clip (ablation)</option>
                </select>
                <label>Calibration seconds</label>
                <input type="number" name="baseline_seconds" value="{{ $bsDef }}" min="3" max="30" step="0.5">
                <label>Smoothing</label>
                <select name="smooth">
                    <option value="moving_average" @selected($def['default_smooth'] === 'moving_average')>moving_average</option>
                    <option value="median" @selected($def['default_smooth'] === 'median')>median</option>
                </select>
                <button class="btn btn-primary" style="margin-top:1.2rem;" type="submit">Run PTFEA</button>
            </form>
            @if($errors->any())
                <ul class="errors">
                    @foreach($errors->all() as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div>
            <div class="panel">
                <h2 class="panel-title">Paper sample clips</h2>
                <p class="muted">FER-2013 Neutral → Happy patterns. Same engine as the evaluation.</p>
                <div class="sample-stack">
                    <form method="POST" action="{{ route('analyze.sample', 'transient') }}">
                        @csrf
                        <button class="sample-btn tone-transient" type="submit">
                            <strong>Transient</strong>
                            <span>Normal → Happy → Normal</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('analyze.sample', 'persistent') }}">
                        @csrf
                        <button class="sample-btn tone-persistent" type="submit">
                            <strong>Persistent</strong>
                            <span>Normal → Happy held</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('analyze.sample', 'recurrent') }}">
                        @csrf
                        <button class="sample-btn tone-recurrent" type="submit">
                            <strong>Recurrent</strong>
                            <span>Happy leaves and returns twice</span>
                        </button>
                    </form>
                </div>
            </div>
            <div class="panel">
                <h2 class="panel-title">Real-face sample clips</h2>
                <p class="muted">CREMA-D actor video (public dataset): the same person's neutral takes form the baseline, then Happy appears.</p>
                <div class="sample-stack">
                    @foreach(['real_transient' => ['Transient', 'Neutral → Happy → Neutral'], 'real_persistent' => ['Persistent', 'Neutral → Happy held'], 'real_recurrent' => ['Recurrent', 'Happy appears twice']] as $kind => [$title, $sub])
                        <form method="POST" action="{{ route('analyze.sample', $kind) }}">
                            @csrf
                            <button class="sample-btn tone-{{ strtolower($title) }}" type="submit">
                                <strong>{{ $title }} · real face</strong>
                                <span>{{ $sub }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
            <div class="panel">
                <h2 class="panel-title">What you will get</h2>
                <ul class="plain-list">
                    <li>Shift class (T / P / R)</li>
                    <li>Deviation timeline vs personal τ</li>
                    <li>Segment duration, peak, return flags</li>
                    <li>JSON for the paper appendix</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
