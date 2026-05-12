<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Kyc\Models\KycSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KycSubmission
 *
 * Admin-scoped view includes PII (full BVN, merchant snapshot, document refs)
 * that we don't expose on the merchant-facing resource.
 */
final class AdminKycSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $merchant = $this->resource->merchant;

        return [
            'id' => $this->id,
            'submission_type' => $this->submission_type,
            'tier' => $this->tier,
            'status' => $this->status,
            'bvn' => $this->bvn,
            'bvn_verified_at' => $this->bvn_verified_at?->toIso8601String(),
            'cac_class' => $this->cac_class,
            'rc_number' => $this->rc_number,
            'tin' => $this->tin,
            'directors' => $this->directors,
            'documents' => $this->documents,
            'risk_flags' => $this->risk_flags,
            'rejection_reasons' => $this->rejection_reasons,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewer_id' => $this->reviewer_id,
            'merchant' => $merchant === null ? null : [
                'id' => $merchant->id,
                'type' => $merchant->type,
                'status' => $merchant->status,
                'business_name' => $merchant->business_name,
                'industry_mcc' => $merchant->industry_mcc,
                'support_email' => $merchant->support_email,
                'website' => $merchant->website,
                'expected_volume_band' => $merchant->expected_volume_band,
            ],
        ];
    }
}
