<?php

namespace App\Http\Controllers;

use App\Support\ResearchMetrics;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(): View
    {
        return view('landing.index', [
            'metrics' => ResearchMetrics::load(),
        ]);
    }
}
