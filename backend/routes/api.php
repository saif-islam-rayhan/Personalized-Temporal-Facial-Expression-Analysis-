<?php

use App\Http\Controllers\Api\AnalysisController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'ok' => true,
    'service' => 'PTFEA Laravel API',
    'python_bridge' => true,
]));

Route::post('/analyses', [AnalysisController::class, 'store']);
Route::get('/analyses/{uuid}', [AnalysisController::class, 'show']);
Route::get('/analyses/{uuid}/timeline', [AnalysisController::class, 'timeline']);
