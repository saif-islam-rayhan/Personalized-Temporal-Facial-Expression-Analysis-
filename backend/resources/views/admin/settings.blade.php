@extends('layouts.admin')

@section('title', 'Settings')
@section('heading', 'Settings')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / System @endsection

@php
    use App\Support\SystemHealth as SH;
    $meter = function ($used, $total) {
        if (! $total) return null;
        $f = $used / $total;
        return ['f' => $f, 'c' => $f > .85 ? '#dc3c3d' : ($f > .7 ? '#fbb315' : '#0aac23')];
    };
    $ram = $meter(($res['ram_total'] ?? 0) - ($res['ram_available'] ?? 0), $res['ram_total']);
    $swap = $meter(($res['swap_total'] ?? 0) - ($res['swap_free'] ?? 0), $res['swap_total']);
    $disk = $meter(($res['disk_total'] ?? 0) - ($res['disk_free'] ?? 0), $res['disk_total']);
@endphp

@section('content')
<div class="a-grid g-3">
    @foreach([
        ['RAM', $ram, SH::bytes($res['ram_available']).' free of '.SH::bytes($res['ram_total']), 'cpu'],
        ['Swap (on SSD)', $swap, SH::bytes($res['swap_free']).' free of '.SH::bytes($res['swap_total']), 'refresh'],
        ['Disk', $disk, SH::bytes($res['disk_free']).' free of '.SH::bytes($res['disk_total']), 'file'],
    ] as [$label, $m, $sub, $icon])
        <div class="a-card kpi">
            <div class="kpi-k"><x-icon :name="$icon"/> {{ $label }}</div>
            <div class="kpi-v">{{ $m ? round(100 * $m['f']).'%' : '—' }}</div>
            <div class="kpi-s">{{ $sub }}</div>
            @if($m)<div class="meter"><span style="width: {{ 100 * $m['f'] }}%; background: {{ $m['c'] }}"></span></div>@endif
        </div>
    @endforeach
</div>

<div class="a-grid g-2">
    <section class="a-card">
        <div class="a-card-h"><div><h2>Engine checks</h2><p>Files the Python pipeline needs</p></div></div>
        <ul class="checks">
            @foreach($health as $c)
                <li class="{{ $c['ok'] ? 'ok' : 'bad' }}"><x-icon :name="$c['ok'] ? 'check' : 'x'"/><span>{{ $c['label'] }}</span><code title="{{ $c['detail'] }}">{{ $c['detail'] }}</code></li>
            @endforeach
        </ul>
        <div class="a-alert info" style="margin:1rem 0 0;"><x-icon name="cpu"/><div>Batch scripts size their worker pool from free RAM and restart workers in small batches (<code>src/resources.py</code>), so long runs no longer fill memory.</div></div>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Python bridge</h2><p>Read from <code>config/ptfea.php</code> and <code>.env</code></p></div></div>
        <dl class="a-kv">
            <dt>Repo root</dt><dd><code>{{ $settings['repo_root'] }}</code></dd>
            <dt>Python</dt><dd><code>{{ $settings['python'] }}</code></dd>
            <dt>Analyze script</dt><dd><code>{{ $settings['analyze_script'] }}</code></dd>
            <dt>Timeout</dt><dd>{{ $settings['timeout_seconds'] }}s</dd>
            <dt>Real sample actor</dt><dd>{{ $settings['real_sample_actor'] }}</dd>
            <dt>PTFEA storage</dt><dd>{{ SH::bytes($res['ptfea_storage']) }} in storage/app/ptfea</dd>
            <dt>Load average</dt><dd>{{ $res['load'] ? implode(' · ', array_map(fn ($v) => number_format($v, 2), $res['load'])) : '—' }}{{ $res['cpus'] ? ' ('.$res['cpus'].' CPUs)' : '' }}</dd>
            <dt>PHP · Laravel</dt><dd>{{ $res['php'] }} · {{ $res['laravel'] }}</dd>
            @php
                $live = \App\Support\LiveEngine::healthy();
                $upl = ini_get('upload_max_filesize'); $uplBytes = (int) $upl * (str_ends_with(strtoupper($upl), 'G') ? 1 << 30 : (str_ends_with(strtoupper($upl), 'M') ? 1 << 20 : 1));
            @endphp
            <dt>Live camera engine</dt><dd>@if($live)<span class="ok-dot"></span>running on <code>{{ \App\Support\LiveEngine::url() }}</code>@else<span class="ok-dot off"></span>not running (starts when you press Start on <a href="{{ route('admin.live') }}">Live camera</a>)@endif</dd>
            <dt>Upload limit</dt><dd>{{ $upl }}@if($uplBytes < 100 * 1048576) <span class="tag" style="color:#ffe2a3;border-color:rgba(251,179,21,.45)">too small: start the app with backend/serve.sh</span>@endif</dd>
        </dl>
        <p class="muted" style="font-size:.8rem;margin:1rem 0 0;">Detection thresholds live in <code>configs/default.yaml</code> (and <code>configs/real_video.yaml</code> for talking faces) at the repo root.</p>
    </section>
</div>

<section class="a-card" id="profile">
    <div class="a-card-h"><div><h2>Your profile</h2><p>{{ auth()->user()->email }}</p></div></div>
    <form method="POST" action="{{ route('admin.settings.profile') }}" style="max-width:520px;">
        @csrf @method('PATCH')
        <div class="a-field"><label for="pname">Name</label><input id="pname" name="name" value="{{ old('name', auth()->user()->name) }}" required></div>
        <div class="a-field"><label for="cur">Current password</label><input id="cur" type="password" name="current_password" autocomplete="current-password"><small>Needed only to change the password.</small></div>
        <div class="a-grid g-2">
            <div class="a-field"><label for="np">New password</label><input id="np" type="password" name="password" autocomplete="new-password"></div>
            <div class="a-field"><label for="np2">Repeat new password</label><input id="np2" type="password" name="password_confirmation" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><x-icon name="check" :size="15"/> Save profile</button>
    </form>
</section>
@endsection
