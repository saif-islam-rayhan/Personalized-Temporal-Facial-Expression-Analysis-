@php use App\Support\SystemHealth as SH; @endphp
<div class="a-grid g-4 set-stats">
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="analyses"/> Analyses</div><div class="kpi-v">{{ number_format($counts['analyses']) }}</div><div class="kpi-s">{{ $counts['failed'] }} failed</div></div>
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="film"/> Video &amp; results</div><div class="kpi-v">{{ SH::bytes($counts['storage']) }}</div><div class="kpi-s">storage/app/ptfea</div></div>
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="database"/> Database</div><div class="kpi-v">{{ $counts['db'] !== null ? SH::bytes($counts['db']) : '—' }}</div><div class="kpi-s">{{ config('database.default') }}</div></div>
    <div class="a-card kpi"><div class="kpi-k"><x-icon name="activity"/> Activity entries</div><div class="kpi-v">{{ number_format($counts['activity']) }}</div><div class="kpi-s">audit trail</div></div>
</div>

<section class="a-card">
    <div class="a-card-h"><div><h2>Maintenance tasks</h2><p>Each task is recorded in the activity log. Deleted analyses remove their video and result files too, and cannot be restored.</p></div></div>
    <ul class="mt-list">
        <li>
            <span class="mt-i"><x-icon name="database"/></span>
            <div class="mt-t"><b>Download a database backup</b><small>A consistent copy of every analysis record, user and setting (videos are not included). Keep it somewhere safe: it contains password hashes.</small></div>
            <form method="POST" action="{{ route('admin.settings.maintenance', 'backup') }}">@csrf<button class="btn btn-soft btn-sm" type="submit" @disabled($counts['db'] === null)><x-icon name="download" :size="15"/> Download .sqlite</button></form>
        </li>
        <li>
            <span class="mt-i"><x-icon name="refresh"/></span>
            <div class="mt-t"><b>Clear caches</b><small>Rebuilds compiled views, config, routes and the settings cache. Safe at any time; use it after editing <code>.env</code>.</small></div>
            <form method="POST" action="{{ route('admin.settings.maintenance', 'cache') }}">@csrf<button class="btn btn-soft btn-sm" type="submit"><x-icon name="refresh" :size="15"/> Clear caches</button></form>
        </li>
        <li>
            <span class="mt-i warn"><x-icon name="alert"/></span>
            <div class="mt-t"><b>Delete failed analyses</b><small>{{ $counts['failed'] ? $counts['failed'].' failed '.\Illuminate\Support\Str::plural('run', $counts['failed']).' and their uploaded videos.' : 'No failed runs right now.' }}</small></div>
            <form method="POST" action="{{ route('admin.settings.maintenance', 'failed') }}" data-confirm="Delete {{ $counts['failed'] }} failed analyses and their files?">@csrf<button class="btn btn-danger btn-sm" type="submit" @disabled(! $counts['failed'])><x-icon name="trash" :size="15"/> Delete failed</button></form>
        </li>
        <li>
            <span class="mt-i warn"><x-icon name="clock"/></span>
            <div class="mt-t"><b>Delete old analyses</b><small>Frees disk space. Starred analyses are kept unless you tick the box.</small></div>
            <form method="POST" action="{{ route('admin.settings.maintenance', 'older') }}" class="mt-inline" data-confirm="Delete analyses older than the chosen number of days, with their videos?">
                @csrf
                <label class="mt-days">Older than <input type="number" name="days" value="90" min="1" max="3650" required> days</label>
                <label class="mt-chk"><input type="checkbox" name="include_starred" value="1"> include starred</label>
                <button class="btn btn-danger btn-sm" type="submit"><x-icon name="trash" :size="15"/> Delete</button>
            </form>
        </li>
        <li>
            <span class="mt-i"><x-icon name="activity"/></span>
            <div class="mt-t"><b>Prune the activity log</b><small>Removes audit entries older than the chosen age (at least 7 days are always kept).</small></div>
            <form method="POST" action="{{ route('admin.settings.maintenance', 'activity') }}" class="mt-inline" data-confirm="Remove old activity log entries?">
                @csrf
                <label class="mt-days">Older than <input type="number" name="days" value="180" min="7" max="3650" required> days</label>
                <button class="btn btn-soft btn-sm" type="submit"><x-icon name="trash" :size="15"/> Prune</button>
            </form>
        </li>
    </ul>
</section>
