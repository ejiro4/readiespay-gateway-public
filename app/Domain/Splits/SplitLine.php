<?php

declare(strict_types=1);

namespace App\Domain\Splits;

final class SplitLine
{
    public function __construct(
        public readonly int $subaccountId,
        public readonly ?string $label,
        public readonly string $mode,
        public readonly int $value,
        public readonly int $rawMinor,
        public readonly int $feeBorneMinor,
        public readonly int $netMinor,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'subaccount_id' => $this->subaccountId,
            'label' => $this->label,
            'mode' => $this->mode,
            'value' => $this->value,
            'raw_minor' => $this->rawMinor,
            'fee_borne_minor' => $this->feeBorneMinor,
            'net_minor' => $this->netMinor,
        ];
    }
}
