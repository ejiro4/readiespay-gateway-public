<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Kyc\Models\KycSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KycSubmission
 */
final class KycSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'submission_type' => $this->submission_type,
            'tier' => $this->tier,
            'status' => $this->status,
            'bvn_last4' => $this->bvn ? substr($this->bvn, -4) : null,
            'bvn_verified_at' => $this->bvn_verified_at?->toIso8601String(),
            'rc_number' => $this->rc_number,
            'tin' => $this->tin,
            'risk_flags' => $this->risk_flags,
            'rejection_reasons' => $this->rejection_reasons,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
