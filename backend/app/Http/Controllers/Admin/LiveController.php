<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\LiveEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        return response()->json(LiveEngine::start($request->getSchemeAndHttpHost()));
    }
}
