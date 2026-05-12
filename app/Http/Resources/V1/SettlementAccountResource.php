<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\Models\MerchantSettlementAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MerchantSettlementAccount
 */
final class SettlementAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nuban' => $this->nuban,
            'bank_code' => $this->bank_code,
            'bank_name' => $this->bank_name,
            'account_name' => $this->account_name,
            'label' => $this->label,
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_via' => $this->verified_via,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
