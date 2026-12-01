<?php

namespace App\Providers;

use App\Core\Capture\Schemas\EventSchemaRegistry;
use App\Core\Tenancy\TenantContext;
use App\Helpers\Provider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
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

        // Queue workers reuse one database session, so every job starts and ends with no tenant.
        Queue::before(fn () => $this->app->make(TenantContext::class)->clear());
        Queue::after(fn () => $this->app->make(TenantContext::class)->clear());
        Queue::failing(fn () => $this->app->make(TenantContext::class)->clear());

        foreach (['actor', 'origin', 'site', 'event'] as $parameter) {
            Route::pattern($parameter, '[0-9a-fA-F-]{36}');
        }

        Route::pattern('batch', '[A-Z]{1,4}-[0-9A-Z-]{1,32}');

        // Force https
        if (config('app.env') === 'production' || config('app.force_https')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth-attempts', function (Request $request) {
            return Limit::perMinute(6)->by($request->route()?->getName().'|'.$request->ip());
        });

        Provider::rateLimitCodeRequests();
        Provider::startLogger();
    }
}
