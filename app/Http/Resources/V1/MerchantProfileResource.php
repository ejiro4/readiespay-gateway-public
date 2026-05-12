<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\Models\Merchant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Merchant
 */
final class MerchantProfileResource extends JsonResource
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
            'industry_mcc' => $this->industry_mcc,
            'website' => $this->website,
            'support_email' => $this->support_email,
            'support_phone' => $this->support_phone,
            'expected_volume_band' => $this->expected_volume_band,
            'kyc_tier_current' => $this->kyc_tier_current,
            'kyc_tier_target' => $this->kyc_tier_target,
            'live_activation_requested_at' => $this->live_activation_requested_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'editable_fields' => array_values(array_filter([
                'business_name',
                'industry_mcc',
                'website',
                'support_email',
                'support_phone',
                'expected_volume_band',
                $this->status === 'sandbox' ? 'type' : null,
            ])),
        ];
    }
}
