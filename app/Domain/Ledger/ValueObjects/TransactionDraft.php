<?php

declare(strict_types=1);

namespace App\Domain\Ledger\ValueObjects;

final readonly class TransactionDraft
{
    /**
     * @param  array<string, mixed>|null  $settingsSnapshot
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public string $reference,
        public string $type,
        public string $currency,
        public int $grossAmountMinor,
        public int $netAmountMinor,
        public int $feeAmountMinor = 0,
        public ?string $rail = null,
        public ?int $merchantId = null,
        public ?string $idempotencyKey = null,
        public ?string $requestHash = null,
        public ?string $externalReference = null,
        public ?string $narration = null,
        public ?array $settingsSnapshot = null,
        public ?array $metadata = null,
    ) {
    }
}
