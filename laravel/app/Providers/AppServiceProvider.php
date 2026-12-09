<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('pond-create', function (Request $request) {
            $limit = max(1, (int) config('tirtamina.pond_create_rate_limit_per_minute', 10));
            $key = $request->user()?->id ? 'user:'.$request->user()->id : (string) $request->ip();

            return Limit::perMinute($limit)->by($key);
        });

        RateLimiter::for('oauth', function (Request $request) {
            return Limit::perMinute(15)->by((string) $request->ip());
        });

        RateLimiter::for('ingest', function (Request $request) {
            $key = $request->input('device_uid') ?: $request->input('device_code') ?: $request->ip();

            return Limit::perMinute(120)->by((string) $key);
        });

        RateLimiter::for('commands', function (Request $request) {
            $pondParam = $request->route('pond');
            $pondKey = is_object($pondParam) && isset($pondParam->id)
                ? $pondParam->id
                : (string) ($pondParam ?: $request->ip());

            return Limit::perMinute(5)->by('pond:'.$pondKey);
        });
    }
}
