<?php

namespace App\Providers;

use App\Services\Suitescape\HttpSuitescapeClient;
use App\Services\Suitescape\SuitescapeClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SuitescapeClient::class, HttpSuitescapeClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
