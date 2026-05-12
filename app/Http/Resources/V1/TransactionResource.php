<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Ledger\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
final class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'type' => $this->type,
            'status' => $this->status,
            'rail' => $this->rail,
            'mode' => $this->mode,
            'gross' => $this->money($this->gross_amount_minor),
            'fee' => $this->money($this->fee_amount_minor),
            'net' => $this->money($this->net_amount_minor),
            'customer' => [
                'email' => $this->customer_email,
                'name' => $this->customer_name,
                'phone' => $this->customer_phone,
            ],
            'narration' => $this->narration,
            'external_reference' => $this->external_reference,
            'error_code' => $this->error_code,
            'failure_reason' => $this->failure_reason,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'reversed_at' => $this->reversed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{amount_minor: int, currency: string}
     */
    private function money(int|string|null $amountMinor): array
    {
        return [
            'amount_minor' => (int) ($amountMinor ?? 0),
            'currency' => $this->currency ?? 'NGN',
        ];
    }
}
