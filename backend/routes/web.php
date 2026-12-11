<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AnalysisController as AdminAnalysisController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExperimentsController;
use App\Http\Controllers\Admin\LiveController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\Web\AnalysisPageController;
use App\Support\SampleClips;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('landing');
Route::get('/research', ResearchController::class)->name('research');

Route::get('/analyze', [AnalysisPageController::class, 'create'])->name('analyze');
Route::post('/analyze/sample/{kind}', [AnalysisPageController::class, 'sample'])
    ->whereIn('kind', SampleClips::KINDS)
    ->name('analyze.sample');
Route::post('/analyses', [AnalysisPageController::class, 'store'])->name('analyses.store');
Route::get('/analyses/{uuid}', [AnalysisPageController::class, 'show'])->name('analyses.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/analyses', [AdminAnalysisController::class, 'index'])->name('analyses.index');
    Route::get('/analyses/create', [AdminAnalysisController::class, 'create'])->name('analyses.create');
    Route::get('/analyses/compare', [AdminAnalysisController::class, 'compare'])->name('analyses.compare');
    Route::get('/analyses/export', [AdminAnalysisController::class, 'export'])->name('analyses.export');
    Route::get('/analyses/search', [AdminAnalysisController::class, 'search'])->name('analyses.search');
    Route::post('/analyses', [AdminAnalysisController::class, 'store'])->name('analyses.store');
    Route::get('/live', [AdminAnalysisController::class, 'live'])->name('live');
    Route::post('/live/engine', [LiveController::class, 'start'])->name('live.engine');
    Route::post('/analyses/bulk', [AdminAnalysisController::class, 'bulk'])->name('analyses.bulk');
    Route::post('/analyses/sample/{kind}', [AdminAnalysisController::class, 'sample'])
        ->whereIn('kind', SampleClips::KINDS)->name('analyses.sample');
    Route::get('/analyses/{uuid}', [AdminAnalysisController::class, 'show'])->name('analyses.show');
    Route::patch('/analyses/{uuid}', [AdminAnalysisController::class, 'update'])->name('analyses.update');
    Route::get('/analyses/{uuid}/json', [AdminAnalysisController::class, 'json'])->name('analyses.json');
    Route::get('/analyses/{uuid}/video', [AdminAnalysisController::class, 'video'])->name('analyses.video');
    Route::post('/analyses/{uuid}/retry', [AdminAnalysisController::class, 'retry'])->name('analyses.retry');
    Route::delete('/analyses/{uuid}', [AdminAnalysisController::class, 'destroy'])->name('analyses.destroy');

    Route::get('/experiments', ExperimentsController::class)->name('experiments');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    Route::get('/activity', ActivityController::class)->name('activity');

    Route::get('/settings/{tab?}', SettingsController::class)
        ->whereIn('tab', array_keys(SettingsController::TABS))->name('settings');
    Route::patch('/settings/general', [SettingsController::class, 'general'])->name('settings.general');
    Route::patch('/settings/analysis', [SettingsController::class, 'analysis'])->name('settings.analysis');
    Route::patch('/settings/profile', [SettingsController::class, 'profile'])->name('settings.profile');
    Route::post('/settings/sessions/logout-others', [SettingsController::class, 'logoutOthers'])->name('settings.sessions.logout');
    Route::post('/settings/maintenance/{action}', [SettingsController::class, 'maintenance'])
        ->whereIn('action', ['cache', 'failed', 'older', 'activity', 'backup'])->name('settings.maintenance');
});
