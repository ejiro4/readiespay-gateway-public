<?php

declare(strict_types=1);

namespace App\Domain\Merchants\Services;

use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\ValueObjects\IssuedApiKey;

final class ApiKeyIssuer
{
    public function issue(int $merchantId, string $environment, string $keyType, ?string $name = null): IssuedApiKey
    {
        $prefix = $this->buildPrefix($keyType, $environment);
        $body = $this->randomBody(32);
        $plaintext = $prefix.$body;

        $hash = hash('sha256', $plaintext);
        $displayPrefix = substr($plaintext, 0, 12);
        $lastFour = substr($plaintext, -4);

        $row = ApiKey::create([
            'merchant_id' => $merchantId,
            'environment' => $environment,
            'key_type' => $keyType,
            'key_hash' => $hash,
            'key_prefix' => $displayPrefix,
            'last_four' => $lastFour,
            // Publishable keys are intended for client-side use, safe to surface from the
            // dashboard at any time. Secret keys keep their plaintext in the caller's hands
            // only; we never persist it.
            'plaintext' => $keyType === 'publishable' ? $plaintext : null,
            'name' => $name,
        ]);

        return new IssuedApiKey(
            id: $row->id,
            plaintext: $plaintext,
            prefix: $displayPrefix,
            lastFour: $lastFour,
            environment: $environment,
            keyType: $keyType,
        );
    }

    private function buildPrefix(string $keyType, string $environment): string
    {
        $typeAbbrev = $keyType === 'publishable' ? 'pk' : 'sk';
        $envAbbrev = $environment === 'sandbox' ? 'test' : 'live';

        return "{$typeAbbrev}_{$envAbbrev}_";
    }

    private function randomBody(int $length): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $max = strlen($chars) - 1;
        $body = '';
        for ($i = 0; $i < $length; $i++) {
            $body .= $chars[random_int(0, $max)];
        }

        return $body;
    }
}
