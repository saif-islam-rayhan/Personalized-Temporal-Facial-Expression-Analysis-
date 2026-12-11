<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PTFEA — Laravel Backend</title>
    <style>
        :root { --bg:#0f172a; --card:#1e293b; --text:#e2e8f0; --accent:#38bdf8; --muted:#94a3b8; }
        body { margin:0; font-family: ui-sans-serif, system-ui, sans-serif; background:linear-gradient(160deg,#0f172a,#1e293b 50%,#0b1224); color:var(--text); min-height:100vh; }
        .wrap { max-width:900px; margin:0 auto; padding:2rem 1rem 3rem; }
        h1 { font-size:1.8rem; margin:0 0 .4rem; }
        p.lead { color:var(--muted); margin-top:0; }
        .card { background:rgba(30,41,59,.92); border:1px solid #334155; border-radius:14px; padding:1.25rem; margin:1.25rem 0; }
        label { display:block; font-size:.9rem; margin:.75rem 0 .35rem; color:#cbd5e1; }
        input, select { width:100%; padding:.65rem .75rem; border-radius:8px; border:1px solid #475569; background:#0f172a; color:var(--text); box-sizing:border-box; }
        button { margin-top:1rem; background:var(--accent); color:#0f172a; border:0; border-radius:8px; padding:.7rem 1.1rem; font-weight:700; cursor:pointer; }
        table { width:100%; border-collapse:collapse; font-size:.92rem; }
        th, td { text-align:left; padding:.55rem .35rem; border-bottom:1px solid #334155; }
        a { color:var(--accent); }
        .flash { padding:.75rem 1rem; border-radius:8px; margin-bottom:1rem; }
        .ok { background:#064e3b; }
        .err { background:#7f1d1d; }
        .badge { display:inline-block; padding:.15rem .5rem; border-radius:999px; background:#334155; font-size:.8rem; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>PTFEA Laravel Backend</h1>
    <p class="lead">Python analysis engine stays the same. Laravel handles upload, DB, and API.</p>

    @if(session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif

    <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;">Analyze a face video</h2>
        <form method="POST" action="{{ route('analyses.store') }}" enctype="multipart/form-data">
            @csrf
            <label>Video (mp4)</label>
            <input type="file" name="video" accept="video/*" required>
            <label>Baseline mode</label>
            <select name="baseline_mode">
                <option value="personal">personal</option>
                <option value="global_clip">global_clip</option>
            </select>
            <label>Calibration seconds</label>
            <input type="number" name="baseline_seconds" value="8" min="3" max="30" step="0.5">
            <label>Smooth</label>
            <select name="smooth">
                <option value="moving_average">moving_average</option>
                <option value="median">median</option>
            </select>
            <button type="submit">Run analysis</button>
        </form>
        @if($errors->any())
            <ul style="color:#fca5a5;">
                @foreach($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;">Recent analyses</h2>
        <table>
            <thead>
            <tr><th>File</th><th>Class</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            @forelse($recent as $row)
                <tr>
                    <td>{{ $row->original_filename }}</td>
                    <td><span class="badge">{{ $row->clip_class ?? '—' }}</span></td>
                    <td>{{ $row->status }}</td>
                    <td><a href="{{ route('analyses.show', $row->uuid) }}">open</a></td>
                </tr>
            @empty
                <tr><td colspan="4" style="color:#94a3b8;">No analyses yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p style="color:#94a3b8;font-size:.85rem;">API: <code>POST /api/analyses</code> · <code>GET /api/analyses/{uuid}</code> · <code>GET /api/health</code></p>
</div>
</body>
</html>
