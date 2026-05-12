<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DojahCacVerifier implements CacVerifier
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $appId,
        private readonly string $apiKey,
    ) {}

    public function verify(string $cacNumber, string $cacClass, ?string $expectedRegisteredName = null): CacVerificationResult
    {
        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withHeaders([
                    'AppId' => $this->appId,
                    'Authorization' => $this->apiKey,
                ])
                ->timeout(6)
                ->retry(1, 250)
                ->acceptJson()
                ->get('/api/v1/kyc/cac/basic', ['rc_number' => $cacNumber]);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Dojah CAC verification failed', ['error' => $e->getMessage()]);

            return CacVerificationResult::mismatched('Upstream CAC service unavailable. Retry shortly.', 'dojah');
        } catch (Throwable $e) {
            Log::warning('Dojah CAC verification threw', ['error' => $e->getMessage()]);

            return CacVerificationResult::mismatched('Upstream CAC service unavailable. Retry shortly.', 'dojah');
        }

        if (! $response->successful()) {
            return CacVerificationResult::mismatched(
                $this->extractError($response->json(), 'CAC lookup rejected by upstream.'),
                'dojah',
            );
        }

        $entity = $response->json('entity');
        if (! is_array($entity) || ! isset($entity['company_name'])) {
            return CacVerificationResult::mismatched('CAC record not found.', 'dojah');
        }

        $registeredName = (string) $entity['company_name'];
        $registrationDate = isset($entity['date_of_registration'])
            ? substr((string) $entity['date_of_registration'], 0, 10)
            : null;

        if ($expectedRegisteredName !== null && ! $this->namesMatch($registeredName, $expectedRegisteredName)) {
            return CacVerificationResult::mismatched('CAC registered name does not match the supplied name.', 'dojah');
        }

        return CacVerificationResult::matched($registeredName, $cacClass, $registrationDate, 'dojah');
    }

    private function namesMatch(string $fromCac, string $expected): bool
    {
        $a = preg_replace('/[^a-z0-9]/', '', strtolower($fromCac)) ?? '';
        $b = preg_replace('/[^a-z0-9]/', '', strtolower($expected)) ?? '';

        return $a !== '' && $b !== '' && ($a === $b || str_contains($a, $b) || str_contains($b, $a));
    }

    private function extractError(mixed $body, string $fallback): string
    {
        if (is_array($body)) {
            foreach (['error', 'message', 'detail'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    return $body[$key];
                }
            }
        }

        return $fallback;
    }
}
