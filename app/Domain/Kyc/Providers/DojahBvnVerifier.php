<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DojahBvnVerifier implements BvnVerifier
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $appId,
        private readonly string $apiKey,
    ) {}

    public function verify(string $bvn, ?string $expectedFirstName = null, ?string $expectedLastName = null): BvnVerificationResult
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
                ->get('/api/v1/kyc/bvn/basic', ['bvn' => $bvn]);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Dojah BVN verification failed', ['error' => $e->getMessage()]);

            return BvnVerificationResult::mismatched('Upstream BVN service unavailable. Retry shortly.', 'dojah');
        } catch (Throwable $e) {
            Log::warning('Dojah BVN verification threw', ['error' => $e->getMessage()]);

            return BvnVerificationResult::mismatched('Upstream BVN service unavailable. Retry shortly.', 'dojah');
        }

        if (! $response->successful()) {
            return BvnVerificationResult::mismatched(
                $this->extractError($response->json(), 'BVN lookup rejected by upstream.'),
                'dojah',
            );
        }

        $entity = $response->json('entity');
        if (! is_array($entity) || ! isset($entity['first_name'], $entity['last_name'])) {
            return BvnVerificationResult::mismatched('BVN record missing identity fields.', 'dojah');
        }

        $firstName = (string) $entity['first_name'];
        $lastName = (string) $entity['last_name'];
        $phone = isset($entity['mobile']) ? (string) $entity['mobile'] : null;

        if ($expectedFirstName !== null && ! $this->namesMatch($firstName, $expectedFirstName)) {
            return BvnVerificationResult::mismatched('BVN first name does not match the supplied name.', 'dojah');
        }

        if ($expectedLastName !== null && ! $this->namesMatch($lastName, $expectedLastName)) {
            return BvnVerificationResult::mismatched('BVN last name does not match the supplied name.', 'dojah');
        }

        return BvnVerificationResult::matched($firstName, $lastName, $phone, 'dojah');
    }

    private function namesMatch(string $fromBvn, string $expected): bool
    {
        $a = preg_replace('/[^a-z]/', '', strtolower($fromBvn)) ?? '';
        $b = preg_replace('/[^a-z]/', '', strtolower($expected)) ?? '';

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
