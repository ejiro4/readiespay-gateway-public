<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

use App\Domain\Ledger\Models\Transaction;

final class InitializeChargeResult
{
    /**
     * @param  array<string, mixed>|null  $virtualAccount
     */
    public function __construct(
        public readonly Transaction $transaction,
        public readonly ?string $authorizationUrl = null,
        public readonly ?array $virtualAccount = null,
        public readonly ?string $ussdCode = null,
        public readonly ?string $qrPayload = null,
        public readonly ?string $expiresAt = null,
    ) {
    }
}
