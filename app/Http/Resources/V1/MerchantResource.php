<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\Models\Merchant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Merchant
 */
final class MerchantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'business_name' => $this->business_name,
            'kyc_tier_current' => $this->kyc_tier_current,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
