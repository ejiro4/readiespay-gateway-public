<?php

declare(strict_types=1);

namespace App\Domain\Ledger\ValueObjects;

final readonly class PostingDraft
{
    public function __construct(
        public int $accountId,
        public string $side,
        public int $amountMinor,
        public string $currency,
    ) {
    }

    public static function debit(int $accountId, int $amountMinor, string $currency): self
    {
        return new self($accountId, 'debit', $amountMinor, $currency);
    }

    public static function credit(int $accountId, int $amountMinor, string $currency): self
    {
        return new self($accountId, 'credit', $amountMinor, $currency);
    }
}
