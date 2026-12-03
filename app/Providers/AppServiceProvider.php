<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip().'|'.strtolower((string) $request->input('email'))));

        RateLimiter::for('ingest', fn (Request $request) => Limit::perMinute(config('observe.ingest_rate_limit'))
            ->by(hash('sha256', (string) ($request->bearerToken() ?: $request->header('X-Observe-Token') ?: $request->ip()))));
    }
}
