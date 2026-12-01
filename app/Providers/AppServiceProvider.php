<?php

namespace App\Providers;

use App\Core\Capture\Schemas\EventSchemaRegistry;
use App\Core\Tenancy\TenantContext;
use App\Helpers\Provider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->singleton(EventSchemaRegistry::class, fn () => new EventSchemaRegistry(
            base_path('schemas/events')
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Provider::buildResponseMacros();

        foreach (['actor', 'origin', 'site'] as $parameter) {
            Route::pattern($parameter, '[0-9a-fA-F-]{36}');
        }

        // Force https
        if (config('app.env') === 'production' || config('app.force_https')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        Provider::rateLimitCodeRequests();
        Provider::startLogger();
    }
}
