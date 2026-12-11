<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ResearchMetrics;
use Illuminate\View\View;

class ExperimentsController extends Controller
{
    public function __invoke(): View
    {
        $root = rtrim((string) config('ptfea.repo_root'), '/');
        $read = fn (string $p) => is_file($root.'/'.$p) ? (json_decode((string) file_get_contents($root.'/'.$p), true) ?: []) : [];

        $reports = collect([
            'experiments/real_eval/RESULTS.md' => 'Real-face evaluation (default config)',
            'experiments/real_eval_tuned/RESULTS.md' => 'Real-face evaluation (talking-face config)',
            'experiments/real_learned/RESULTS.md' => 'Learned T/P/R head (leave-one-actor-out)',
            'experiments/real_learned_v3/RESULTS.md' => 'Learned T/P/R head on FER v3 features',
            'reports/phase8/RESULTS.md' => 'Phase 8 results',
        ])->map(fn ($label, $path) => ['label' => $label, 'path' => $path, 'exists' => is_file($root.'/'.$path), 'mtime' => is_file($root.'/'.$path) ? filemtime($root.'/'.$path) : null]);

        return view('admin.experiments', [
            'metrics' => ResearchMetrics::load(),
            'real' => $read('experiments/real_eval/results.json')['backends'] ?? [],
            'tuned' => $read('experiments/real_eval_tuned/results.json')['backends'] ?? [],
            'learned' => $read('experiments/real_learned/results.json'),
            'learnedV3' => $read('experiments/real_learned_v3/results.json'),
            'ferV3' => $read('experiments/fer_finetune_v3/metrics.json'),
            'reports' => $reports,
        ]);
    }
}
