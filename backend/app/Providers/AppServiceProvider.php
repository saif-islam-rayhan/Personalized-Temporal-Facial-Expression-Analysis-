<?php

namespace App\Providers;

use App\Support\AppSettings;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Layouts read the site name, logo and favicon from Settings → General.
        View::composer(['layouts.*', 'auth.*', 'public.*', 'admin.*'], function ($view) {
            $view->with('brand', AppSettings::brand());
        });
    }
}
