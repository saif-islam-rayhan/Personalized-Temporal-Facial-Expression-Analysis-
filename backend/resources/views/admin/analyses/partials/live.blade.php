@php $def = \App\Support\AppSettings::all(); $bsDef = rtrim(rtrim(number_format($def['default_baseline_seconds'], 1), '0'), '.'); @endphp
@php use App\Support\LiveEngine; @endphp
<section class="a-card live" data-live
    data-engine="{{ LiveEngine::url() }}"
    data-token="{{ LiveEngine::token() }}"
    data-start-url="{{ route('admin.live.engine') }}"
    data-store-url="{{ route('admin.analyses.store') }}">
    <div class="a-card-h">
        <div>
            <h2>Live camera analysis</h2>
            <p>Your laptop camera, analyzed while you watch. Look calm for the first seconds: that window becomes your personal baseline.</p>
        </div>
        <span class="engine-chip" data-engine-state="idle"><i></i><span>Engine idle</span></span>
    </div>

    <div class="live-grid">
        <div class="live-stage">
            <video playsinline muted></video>
            <canvas class="live-overlay"></canvas>
            <div class="live-badge" hidden><i></i><span class="ph">Calibrating</span><span class="tm">00:00</span></div>
            <div class="live-cal" hidden>
                <div class="bar"><i></i></div>
                <small>Learning your calm face… <b>0</b>s</small>
            </div>
            <div class="live-noface" hidden><x-icon name="alert" :size="16"/> No face found: move into the frame</div>
            <div class="live-empty">
                <x-icon name="camera" :size="40"/>
                <strong>Camera is off</strong>
                <small>Press Start. The browser asks for camera permission once.</small>
            </div>
        </div>

        <aside class="live-side">
            <div class="live-class">
                <small>Pattern so far</small>
                <div class="pill" data-class>—</div>
                <small class="muted" data-stab>Waiting for the baseline</small>
            </div>
            <div class="live-reads">
                <div><small>Peak deviation</small><strong data-r="M_peak">—</strong></div>
                <div><small>Longest episode</small><strong data-r="D_max">—</strong></div>
                <div><small>Episodes</small><strong data-r="K">—</strong></div>
                <div><small>Returned to baseline</small><strong data-r="N_return">—</strong></div>
            </div>
            <div class="live-emo">
                <h3>Emotion now</h3>
                @foreach(['Neutral', 'Happy', 'Sad', 'Angry', 'Surprise', 'Fear', 'Disgust'] as $e)
                    <div class="row" data-emo="{{ $e }}"><span>{{ $e }}</span><div class="bar"><i></i></div><b>0%</b></div>
                @endforeach
            </div>
            <div class="live-base"><small>Your baseline emotion</small><strong data-base>—</strong></div>
        </aside>
    </div>

    <div class="live-chart-wrap">
        <div class="live-legend">
            <span><i class="sw dev"></i>Deviation from your baseline</span>
            <span><i class="sw tau"></i>Threshold τ</span>
            <span><i class="sw cal"></i>Baseline window</span>
            <span><i class="sw ep"></i>Episode above τ</span>
        </div>
        <canvas class="live-chart" aria-label="Live deviation chart"></canvas>
    </div>

    <div class="live-controls">
        <div class="a-field">
            <label>Feature backend</label>
            <div class="a-seg">
                <label><input type="radio" name="live_backend" value="fer" @checked($def['default_backend'] === 'fer')><span>FER ResNet18</span></label>
                <label><input type="radio" name="live_backend" value="landmarks" @checked($def['default_backend'] === 'landmarks')><span>Landmarks</span></label>
            </div>
        </div>
        <div class="a-field">
            <label>Baseline mode</label>
            <div class="a-seg">
                <label><input type="radio" name="live_mode" value="personal" checked><span>Personal</span></label>
                <label><input type="radio" name="live_mode" value="global_clip"><span>Global (compare)</span></label>
            </div>
        </div>
        <div class="a-field">
            <label for="liveBs">Baseline window: <output id="liveBsOut">{{ $bsDef }}</output>s</label>
            <input id="liveBs" type="range" min="3" max="30" step="0.5" value="{{ $bsDef }}" oninput="liveBsOut.value=this.value" style="accent-color:var(--a-teal)">
        </div>
        <div class="live-buttons">
            <button type="button" class="btn btn-primary" data-live-start><x-icon name="play" :size="16"/> Start camera</button>
            <button type="button" class="btn btn-danger" data-live-stop hidden><x-icon name="stop" :size="16"/> Stop</button>
        </div>
    </div>

    <div class="live-done" hidden>
        <div class="msg"><x-icon name="check" :size="18"/><div><strong data-done-title>Recording finished</strong><small data-done-sub></small></div></div>
        <div class="live-buttons">
            <button type="button" class="btn btn-primary" data-live-save><x-icon name="zap" :size="16"/> Save &amp; run full analysis</button>
            <a class="btn btn-soft" data-live-download download="ptfea-live.webm"><x-icon name="download" :size="16"/> Download recording</a>
            <button type="button" class="btn btn-soft" data-live-discard><x-icon name="trash" :size="16"/> Discard</button>
        </div>
    </div>
    <div class="a-alert" data-live-error hidden><x-icon name="alert"/><div></div></div>
</section>
