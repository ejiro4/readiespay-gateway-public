<?php

declare(strict_types=1);

namespace App\Domain\Ledger\ValueObjects;

final readonly class PostingResult
{
    public function __construct(
        public int $transactionId,
        public string $reference,
        public bool $wasIdempotentReplay = false,
    ) {
    }
}
