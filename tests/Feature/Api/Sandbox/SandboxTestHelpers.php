<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Services\ApiKeyIssuer;

trait SandboxTestHelpers
{
    /**
     * @return array{0: Merchant, 1: string}  Merchant + plaintext sk_test_* token
     */
    protected function setupSandboxMerchant(): array
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $issued = (new ApiKeyIssuer())->issue($merchant->id, 'sandbox', 'secret', 'integration');

        return [$merchant, $issued->plaintext];
    }

    /**
     * @return array{0: Merchant, 1: string}  Merchant + plaintext sk_live_* token
     */
    protected function setupLiveMerchant(): array
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'live']);
        $issued = (new ApiKeyIssuer())->issue($merchant->id, 'live', 'secret', 'production');

        return [$merchant, $issued->plaintext];
    }

    /**
     * @return array{0: Merchant, 1: string}  Merchant + plaintext pk_test_* token
     */
    protected function setupSandboxPublishableKey(): array
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $issued = (new ApiKeyIssuer())->issue($merchant->id, 'sandbox', 'publishable', 'browser');

        return [$merchant, $issued->plaintext];
    }

    protected function revokeKey(string $plaintext): void
    {
        ApiKey::query()
            ->where('key_hash', hash('sha256', $plaintext))
            ->update(['revoked_at' => now()]);
    }
}
