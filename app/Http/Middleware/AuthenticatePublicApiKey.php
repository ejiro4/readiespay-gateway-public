<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Merchants\Models\ApiKey;
use App\Exceptions\Api\InvalidKeyType;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticatePublicApiKey
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $token = $this->extractBearerToken($request);
        if ($token === null) {
            throw new AuthenticationException('Missing or malformed Authorization header.');
        }

        // ReadiesPay API keys carry a known prefix; anything else is treated as
        // a Sanctum personal-access token (used by the merchant dashboard).
        if (str_starts_with($token, 'sk_') || str_starts_with($token, 'pk_')) {
            $this->authenticateApiKey($request, $token);

            return $next($request);
        }

        if ($mode === 'api-key-only') {
            throw new AuthenticationException('This endpoint requires a public API key (`sk_test_*` or `sk_live_*`).');
        }

        $this->authenticateSanctum($request, $token);

        return $next($request);
    }

    private function authenticateApiKey(Request $request, string $token): void
    {
        $apiKey = ApiKey::query()
            ->where('key_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->first();

        if ($apiKey === null) {
            throw new AuthenticationException('API key is invalid or revoked.');
        }

        if ($apiKey->key_type === 'publishable') {
            throw new InvalidKeyType('Publishable keys cannot authenticate this endpoint. Use a secret key (`sk_test_*` or `sk_live_*`).');
        }

        try {
            $apiKey->forceFill(['last_used_at' => now()])->save();
        } catch (\Throwable) {
            // ignore — last_used_at is best-effort.
        }

        $request->attributes->set('api_key', $apiKey);
        $request->attributes->set('merchant_id', (int) $apiKey->merchant_id);
        $request->attributes->set('api_key_environment', (string) $apiKey->environment);
        $request->attributes->set('auth_mode', 'api_key');
    }

    private function authenticateSanctum(Request $request, string $token): void
    {
        $accessToken = PersonalAccessToken::findToken($token);
        if ($accessToken === null) {
            throw new AuthenticationException('Token is invalid or expired.');
        }

        $user = $accessToken->tokenable;
        if ($user === null || ! property_exists($user, 'merchant_id') && ! isset($user->merchant_id)) {
            throw new AuthenticationException('Token does not resolve to a merchant user.');
        }

        $merchantId = $user->merchant_id ?? null;
        if ($merchantId === null) {
            throw new AuthenticationException('Token does not resolve to a merchant user.');
        }

        $request->setUserResolver(fn () => $user);
        $request->attributes->set('merchant_id', (int) $merchantId);
        $request->attributes->set('auth_mode', 'sanctum');
    }

    private function extractBearerToken(Request $request): ?string
    {
        $header = $request->headers->get('Authorization', '');
        if ($header === '' || ! str_starts_with($header, 'Bearer ')) {
            return null;
        }

        $token = trim(substr($header, 7));

        return $token === '' ? null : $token;
    }
}
