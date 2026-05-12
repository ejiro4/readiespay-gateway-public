<?php

declare(strict_types=1);

namespace App\Domain\Merchants\Services;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\ValueObjects\IssuedApiKey;
use App\Exceptions\Api\ValidationFailed;
use Illuminate\Support\Facades\DB;

final class LivePromotion
{
    public function __construct(
        private readonly ApiKeyIssuer $keyIssuer,
    ) {}

    /**
     * Approve a KYC submission: flip the merchant to live, mark the submission
     * approved, and issue live keys if they don't already exist.
     *
     * @return array{merchant: Merchant, submission: KycSubmission, keys: list<IssuedApiKey>}
     */
    public function approve(KycSubmission $submission, int $reviewerId): array
    {
        if ($submission->status === 'approved') {
            throw new ValidationFailed(
                'Submission already approved.',
                [['field' => 'status', 'message' => 'Nothing to do.']],
            );
        }
        if (! in_array($submission->status, ['pending', 'under_review', 'needs_corrections'], true)) {
            throw new ValidationFailed(
                'Only open submissions can be approved.',
                [['field' => 'status', 'message' => 'Current status: '.$submission->status.'.']],
            );
        }

        return DB::transaction(function () use ($submission, $reviewerId) {
            /** @var Merchant $merchant */
            $merchant = $submission->merchant()->lockForUpdate()->first();

            $submission->forceFill([
                'status' => 'approved',
                'reviewer_id' => $reviewerId,
                'reviewed_at' => now(),
                'rejection_reasons' => null,
            ])->save();

            $merchant->forceFill([
                'status' => 'live',
                'kyc_tier_current' => $submission->tier,
            ])->save();

            $keys = $this->ensureLiveKeys($merchant);

            return ['merchant' => $merchant, 'submission' => $submission, 'keys' => $keys];
        });
    }

    /**
     * Reject a submission with a reason list. Merchant goes back to sandbox so
     * they can resubmit. Live keys are not touched (they won't have any yet).
     *
     * @param  list<array{field?: string, message: string}>  $reasons
     */
    public function reject(KycSubmission $submission, int $reviewerId, array $reasons, bool $needsCorrections = false): KycSubmission
    {
        if (! in_array($submission->status, ['pending', 'under_review', 'needs_corrections'], true)) {
            throw new ValidationFailed(
                'Only open submissions can be rejected.',
                [['field' => 'status', 'message' => 'Current status: '.$submission->status.'.']],
            );
        }
        if ($reasons === []) {
            throw new ValidationFailed(
                'At least one rejection reason is required.',
                [['field' => 'reasons', 'message' => 'Provide what the merchant needs to correct.']],
            );
        }

        return DB::transaction(function () use ($submission, $reviewerId, $reasons, $needsCorrections) {
            /** @var Merchant $merchant */
            $merchant = $submission->merchant()->lockForUpdate()->first();

            $submission->forceFill([
                'status' => $needsCorrections ? 'needs_corrections' : 'rejected',
                'reviewer_id' => $reviewerId,
                'reviewed_at' => now(),
                'rejection_reasons' => $reasons,
            ])->save();

            // Send the merchant back to sandbox so they can resubmit. They keep their profile.
            $merchant->forceFill(['status' => 'sandbox'])->save();

            return $submission;
        });
    }

    /**
     * Revoke a previously approved submission. Reverses the live promotion:
     * marks the submission rejected with the supplied reason, returns the
     * merchant to sandbox, and revokes any live API keys still active.
     */
    public function revokeApproval(KycSubmission $submission, int $reviewerId, string $reason): KycSubmission
    {
        if ($submission->status !== 'approved') {
            throw new ValidationFailed(
                'Only approved submissions can have their approval revoked.',
                [['field' => 'status', 'message' => 'Current status: '.$submission->status.'.']],
            );
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new ValidationFailed(
                'A reason is required when revoking approval.',
                [['field' => 'reason', 'message' => 'Provide why the merchant is being moved off live.']],
            );
        }

        return DB::transaction(function () use ($submission, $reviewerId, $reason) {
            /** @var Merchant $merchant */
            $merchant = $submission->merchant()->lockForUpdate()->first();

            $submission->forceFill([
                'status' => 'rejected',
                'reviewer_id' => $reviewerId,
                'reviewed_at' => now(),
                'rejection_reasons' => [['field' => 'approval_revoked', 'message' => $reason]],
            ])->save();

            $merchant->forceFill(['status' => 'sandbox'])->save();

            ApiKey::query()
                ->where('merchant_id', $merchant->id)
                ->where('environment', 'live')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return $submission;
        });
    }

    /**
     * @return list<IssuedApiKey>
     */
    private function ensureLiveKeys(Merchant $merchant): array
    {
        $existing = ApiKey::query()
            ->where('merchant_id', $merchant->id)
            ->where('environment', 'live')
            ->exists();

        if ($existing) {
            return [];
        }

        return [
            $this->keyIssuer->issue($merchant->id, 'live', 'publishable', 'Live publishable'),
            $this->keyIssuer->issue($merchant->id, 'live', 'secret', 'Live secret'),
        ];
    }
}
