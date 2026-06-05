<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Login: 5 attempts per minute keyed by identifier (email/username) + IP.
        // Dual key prevents both credential-stuffing (per-identifier) and
        // distributed brute-force from many accounts on one IP (per-IP).
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by($request->input('login', '') . '|' . $request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        // Registration: 3 new accounts per minute per IP.
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        // Password reset request: 5 per 15 minutes per IP.
        // The controller already enforces 1-minute per-email throttling on top of this.
        RateLimiter::for('forgot-password', function (Request $request) {
            return Limit::perMinutes(15, 5)->by($request->ip());
        });

        // Email verification resend: 3 per 10 minutes keyed by email + IP
        // to prevent inbox-flooding of any specific address.
        RateLimiter::for('resend-verification', function (Request $request) {
            return Limit::perMinutes(10, 3)->by($request->input('email', '') . '|' . $request->ip());
        });
    }
}
