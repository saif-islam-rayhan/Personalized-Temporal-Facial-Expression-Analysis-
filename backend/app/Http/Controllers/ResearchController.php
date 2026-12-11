<?php

namespace App\Http\Controllers;

use App\Support\ResearchMetrics;
use Illuminate\View\View;

class ResearchController extends Controller
{
    public function __invoke(): View
    {
        return view('research.index', [
            'metrics' => ResearchMetrics::load(),
        ]);
    }
}
