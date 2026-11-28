<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Services\Suitescape\HttpSuitescapeClient;
use App\Services\Suitescape\SuitescapeClient;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        // Per user, so minting extra tokens doesn't buy more requests.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->getKey() ?? $request->ip()));
        RateLimiter::for('api-sign-in', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        Scramble::configure()->withDocumentTransformers(
            fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer')),
        );

        Gate::define('viewApiDocs', fn (User $user) => $user->role === Role::Manager
            && (! $this->app->isProduction() || config('scramble.enabled_in_production')));

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(8));
    }
}
