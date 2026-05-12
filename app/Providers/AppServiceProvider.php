<?php

namespace App\Providers;

use App\Domain\Kyc\Providers\BvnVerifier;
use App\Domain\Kyc\Providers\CacVerifier;
use App\Domain\Kyc\Providers\DojahBvnVerifier;
use App\Domain\Kyc\Providers\DojahCacVerifier;
use App\Domain\Kyc\Providers\StubBvnVerifier;
use App\Domain\Kyc\Providers\StubCacVerifier;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stubs cover dev/test; real Dojah verifiers bind when DOJAH_API_KEY is present.
        if (! empty(config('services.dojah.api_key'))) {
            $this->app->bind(BvnVerifier::class, fn () => new DojahBvnVerifier(
                baseUrl: (string) config('services.dojah.base_url'),
                appId: (string) config('services.dojah.app_id'),
                apiKey: (string) config('services.dojah.api_key'),
            ));
            $this->app->bind(CacVerifier::class, fn () => new DojahCacVerifier(
                baseUrl: (string) config('services.dojah.base_url'),
                appId: (string) config('services.dojah.app_id'),
                apiKey: (string) config('services.dojah.api_key'),
            ));
        } else {
            $this->app->bind(BvnVerifier::class, StubBvnVerifier::class);
            $this->app->bind(CacVerifier::class, StubCacVerifier::class);
        }
    }

    public function boot(): void
    {
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $base = rtrim((string) config('app.portal_url', env('PORTAL_URL', 'https://dashboard.readiespay.com')), '/');

            return sprintf(
                '%s/reset-password?token=%s&email=%s',
                $base,
                $token,
                urlencode($notifiable->getEmailForPasswordReset())
            );
        });

        RateLimiter::for('auth-attempts', function (Request $request) {
            $limit = $this->app->environment('local') ? 60 : 6;

            return Limit::perMinute($limit)->by($request->ip());
        });
    }
}
