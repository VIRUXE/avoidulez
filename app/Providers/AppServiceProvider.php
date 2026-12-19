<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The live site sits behind a proxy that talks plain HTTP to the server,
        // so links would come out as http:// without this.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
