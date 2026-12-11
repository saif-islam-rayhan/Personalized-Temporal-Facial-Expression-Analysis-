<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Support\ResearchMetrics;
use App\Support\SystemHealth;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $total = Analysis::count();
        $done = Analysis::where('status', 'done')->count();
        $failed = Analysis::where('status', 'failed')->count();
        $running = Analysis::whereIn('status', ['pending', 'running'])->count();
        $avgMs = (int) Analysis::where('status', 'done')->whereNotNull('duration_ms')->avg('duration_ms');

        // runs per day, last 14 days, split by outcome
        $days = collect(range(13, 0))->map(fn ($d) => Carbon::today()->subDays($d));
        $rows = Analysis::where('created_at', '>=', $days->first())->get(['created_at', 'status', 'clip_class']);
        $daily = $days->map(fn (Carbon $day) => [
            'date' => $day->format('M j'),
            'iso' => $day->toDateString(),
            'done' => $rows->filter(fn ($r) => $r->created_at->isSameDay($day) && $r->status === 'done')->count(),
            'failed' => $rows->filter(fn ($r) => $r->created_at->isSameDay($day) && $r->status !== 'done')->count(),
        ])->values();

        $classes = ['Transient', 'Persistent', 'Recurrent', 'BaselineStable'];
        $byClassRaw = Analysis::where('status', 'done')->pluck('clip_class')->map(fn ($c) => explode('/', (string) $c)[0])->countBy();
        $byClass = collect($classes)->mapWithKeys(fn ($c) => [$c => (int) ($byClassRaw[$c] ?? 0)]);

        $byBackend = Analysis::selectRaw("COALESCE(feature_backend, 'fer') as k, COUNT(*) as c")->groupBy('k')->pluck('c', 'k');
        $bySource = Analysis::selectRaw("COALESCE(source, 'upload') as k, COUNT(*) as c")->groupBy('k')->pluck('c', 'k');

        $week = Analysis::where('created_at', '>=', now()->subDays(7))->count();
        $prevWeek = Analysis::whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->count();

        return view('admin.dashboard', [
            'total' => $total,
            'done' => $done,
            'failed' => $failed,
            'running' => $running,
            'successRate' => $total ? $done / $total : null,
            'avgMs' => $avgMs ?: null,
            'week' => $week,
            'prevWeek' => $prevWeek,
            'daily' => $daily,
            'byClass' => $byClass,
            'byBackend' => $byBackend,
            'bySource' => $bySource,
            'starred' => Analysis::where('is_starred', true)->latest()->limit(5)->get(),
            'recent' => Analysis::latest()->limit(7)->get(),
            'activity' => ActivityLog::with('user')->latest('created_at')->limit(8)->get(),
            'metrics' => ResearchMetrics::load(),
            'health' => SystemHealth::checks(),
            'res' => SystemHealth::resources(),
        ]);
    }
}
