<?php

declare(strict_types=1);

namespace App\Domain\Splits;

final class SplitBreakdown
{
    /**
     * @param  list<SplitLine>  $lines
     */
    public function __construct(
        public readonly int $grossMinor,
        public readonly int $feeMinor,
        public readonly string $bearerType,
        public readonly int $merchantGrossMinor,
        public readonly int $merchantFeeBorneMinor,
        public readonly int $merchantNetMinor,
        public readonly int $subaccountPayoutMinor,
        public readonly array $lines,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'gross_minor' => $this->grossMinor,
            'fee_minor' => $this->feeMinor,
            'bearer_type' => $this->bearerType,
            'merchant' => [
                'gross_minor' => $this->merchantGrossMinor,
                'fee_borne_minor' => $this->merchantFeeBorneMinor,
                'net_minor' => $this->merchantNetMinor,
            ],
            'subaccount_payout_minor' => $this->subaccountPayoutMinor,
            'lines' => array_map(fn (SplitLine $l) => $l->toArray(), $this->lines),
        ];
    }
}
