<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Core\Tenancy\TenantContext::class);
        $this->app->singleton(\App\Core\Capture\Schemas\EventSchemaRegistry::class, fn () => new \App\Core\Capture\Schemas\EventSchemaRegistry(
            base_path('schemas/events')
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Helpers\Provider::buildResponseMacros();

        // Force https
        if (config('app.env') === 'production' || config('app.force_https')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        \App\Helpers\Provider::rateLimitCodeRequests();
        \App\Helpers\Provider::startLogger();
    }
}
