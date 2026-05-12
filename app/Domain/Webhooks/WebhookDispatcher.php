<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

use App\Support\CanonicalJson;
use App\Support\Ulid;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class WebhookDispatcher
{
    /**
     * Sign and synchronously POST an event to the given URL.
     *
     * Signature format mirrors docs/openapi.yaml:
     *   X-Readies-Signature: t=<unix_ts>,v1=<hex_hmac>
     *   v1 = hmac_sha512( "${t}.${raw_body}", secret )
     *
     * @param  array<string, mixed>  $payload
     * @return DeliveryResult
     */
    public function deliver(string $url, string $secret, array $payload, ?string $eventId = null): DeliveryResult
    {
        $eventId ??= Ulid::generate('evt');
        $timestamp = (string) time();
        $body = CanonicalJson::encode($payload);
        $signature = hash_hmac('sha512', "{$timestamp}.{$body}", $secret);

        $start = microtime(true);

        try {
            $response = Http::withHeaders([
                'X-Readies-Signature' => "t={$timestamp},v1={$signature}",
                'X-Readies-Event-Id' => $eventId,
                'Content-Type' => 'application/json',
                'User-Agent' => 'ReadiesPay-Webhooks/1.0',
            ])
                ->connectTimeout(5)
                ->timeout(15)
                ->withBody($body, 'application/json')
                ->post($url);

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            return new DeliveryResult(
                status: $response->status(),
                latencyMs: $latencyMs,
                eventId: $eventId,
                bodyExcerpt: substr($response->body(), 0, 500),
                error: null,
            );
        } catch (ConnectionException $e) {
            return new DeliveryResult(
                status: null,
                latencyMs: (int) round((microtime(true) - $start) * 1000),
                eventId: $eventId,
                bodyExcerpt: null,
                error: 'connection_failed: '.$e->getMessage(),
            );
        }
    }

    /**
     * Verify an inbound signature — used by tests, and by merchants in their own code.
     */
    public static function verify(string $signatureHeader, string $rawBody, string $secret, int $toleranceSeconds = 300): bool
    {
        $parts = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            [$k, $v] = array_pad(explode('=', trim($segment), 2), 2, '');
            $parts[$k] = $v;
        }

        $t = $parts['t'] ?? null;
        $v1 = $parts['v1'] ?? null;
        if ($t === null || $v1 === null) {
            return false;
        }

        if (abs(time() - (int) $t) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha512', "{$t}.{$rawBody}", $secret);

        return hash_equals($expected, $v1);
    }
}
