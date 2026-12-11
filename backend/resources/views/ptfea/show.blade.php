<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analysis {{ $analysis->uuid }}</title>
    <style>
        body { margin:0; font-family: ui-sans-serif, system-ui, sans-serif; background:#0f172a; color:#e2e8f0; }
        .wrap { max-width:900px; margin:0 auto; padding:2rem 1rem; }
        a { color:#38bdf8; }
        .card { background:#1e293b; border:1px solid #334155; border-radius:14px; padding:1.25rem; margin:1rem 0; }
        img { max-width:100%; border-radius:10px; border:1px solid #334155; }
        pre { background:#0b1220; padding:1rem; overflow:auto; border-radius:10px; font-size:.8rem; }
        .big { font-size:1.6rem; font-weight:700; color:#38bdf8; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="{{ route('home') }}">← Back</a></p>
    <h1>Result</h1>
    <div class="card">
        <div class="big">{{ $analysis->clip_class ?? 'N/A' }}</div>
        <p>Status: <strong>{{ $analysis->status }}</strong></p>
        <p>File: {{ $analysis->original_filename }}</p>
        <p>Mode: {{ $analysis->baseline_mode }} · Smooth: {{ $analysis->smooth }} · tau: {{ $analysis->tau }} · K: {{ $analysis->segment_count }}</p>
        @if($analysis->error)
            <p style="color:#fca5a5;">Error: {{ $analysis->error }}</p>
        @endif
    </div>

    @if($analysis->timeline_path && file_exists($analysis->timeline_path))
        <div class="card">
            <h2 style="margin-top:0;font-size:1.1rem;">Timeline</h2>
            <img src="{{ url('/api/analyses/'.$analysis->uuid.'/timeline') }}" alt="timeline">
        </div>
    @endif

    <div class="card">
        <h2 style="margin-top:0;font-size:1.1rem;">JSON</h2>
        <pre>{{ json_encode($analysis->result_json, JSON_PRETTY_PRINT) }}</pre>
    </div>
</div>
</body>
</html>
