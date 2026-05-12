<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Services;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Kyc\Providers\BvnVerifier;
use App\Domain\Kyc\Providers\CacVerifier;
use App\Domain\Merchants\Models\Merchant;
use App\Exceptions\Api\ValidationFailed;
use Illuminate\Support\Facades\DB;

final class KycSubmissionService
{
    public function __construct(
        private readonly BvnVerifier $bvnVerifier,
        private readonly CacVerifier $cacVerifier,
    ) {}

    /**
     * Create a sole-prop KYC submission. Runs BVN verification inline; the rest
     * (document review, risk scoring) is handled by the admin compliance queue.
     *
     * @param  array{bvn: string, documents: array<string, array<string, mixed>>}  $payload
     */
    public function submitSoleProp(Merchant $merchant, array $payload): KycSubmission
    {
        $this->guardStatus($merchant);
        if ($merchant->type !== 'sole_prop') {
            throw new ValidationFailed(
                'This submission flow is for sole proprietors only.',
                [['field' => 'type', 'message' => 'Merchant type is '.$merchant->type.'.']],
            );
        }
        $this->guardOpenSubmission($merchant);

        return DB::transaction(function () use ($merchant, $payload) {
            $bvnResult = $this->bvnVerifier->verify($payload['bvn']);

            $riskFlags = [];
            if (! $bvnResult->matched) {
                $riskFlags[] = [
                    'code' => 'bvn_mismatch',
                    'message' => $bvnResult->reason ?? 'BVN did not verify.',
                ];
            }

            $submission = KycSubmission::create([
                'merchant_id' => $merchant->id,
                'tier' => 'tier2',
                'submission_type' => 'sole_prop',
                'status' => 'pending',
                'bvn' => $payload['bvn'],
                'bvn_verified_at' => $bvnResult->matched ? now() : null,
                'documents' => $payload['documents'],
                'risk_flags' => $riskFlags === [] ? null : $riskFlags,
                'submitted_at' => now(),
            ]);

            $this->flipMerchantUnderReview($merchant);

            return $submission;
        });
    }

    /**
     * Create an LTD/BN/PLC/LLP KYC submission. Runs CAC + each director's BVN
     * inline; document review happens in the compliance queue.
     *
     * @param  array{
     *     cac_class: string,
     *     cac_number: string,
     *     tin?: ?string,
     *     directors: array<int, array{name: string, bvn: string}>,
     *     documents: array<string, array<string, mixed>>
     * }  $payload
     */
    public function submitLtd(Merchant $merchant, array $payload): KycSubmission
    {
        $this->guardStatus($merchant);
        if ($merchant->type !== 'ltd' && $merchant->type !== 'aggregator') {
            throw new ValidationFailed(
                'This submission flow is for registered businesses (BN, LTD, PLC, LLP) and aggregators.',
                [['field' => 'type', 'message' => 'Merchant type is '.$merchant->type.'.']],
            );
        }
        $this->guardOpenSubmission($merchant);

        return DB::transaction(function () use ($merchant, $payload) {
            $riskFlags = [];

            $cacResult = $this->cacVerifier->verify(
                cacNumber: $payload['cac_number'],
                cacClass: $payload['cac_class'],
                expectedRegisteredName: $merchant->business_name,
            );
            if (! $cacResult->matched) {
                $riskFlags[] = [
                    'code' => 'cac_mismatch',
                    'message' => $cacResult->reason ?? 'CAC record did not verify.',
                ];
            }

            $directors = [];
            $allDirectorsVerified = true;
            foreach ($payload['directors'] as $director) {
                $bvnResult = $this->bvnVerifier->verify($director['bvn']);
                if (! $bvnResult->matched) {
                    $allDirectorsVerified = false;
                    $riskFlags[] = [
                        'code' => 'director_bvn_mismatch',
                        'message' => 'Director '.$director['name'].': '.($bvnResult->reason ?? 'BVN did not verify.'),
                    ];
                }
                $directors[] = [
                    'name' => $director['name'],
                    'bvn_last4' => substr($director['bvn'], -4),
                    'bvn_verified_at' => $bvnResult->matched ? now()->toIso8601String() : null,
                ];
            }

            $submission = KycSubmission::create([
                'merchant_id' => $merchant->id,
                'tier' => 'tier2',
                'submission_type' => $merchant->type, // 'ltd' or 'aggregator'
                'status' => 'pending',
                'cac_class' => $payload['cac_class'],
                'rc_number' => $payload['cac_number'],
                'tin' => $payload['tin'] ?? null,
                'bvn_verified_at' => $allDirectorsVerified ? now() : null,
                'directors' => $directors,
                'documents' => $payload['documents'],
                'risk_flags' => $riskFlags === [] ? null : $riskFlags,
                'submitted_at' => now(),
            ]);

            $this->flipMerchantUnderReview($merchant);

            return $submission;
        });
    }

    private function flipMerchantUnderReview(Merchant $merchant): void
    {
        $merchant->forceFill([
            'status' => 'under_review',
            'kyc_tier_target' => 'tier2',
            'live_activation_requested_at' => now(),
        ])->save();
    }

    private function guardStatus(Merchant $merchant): void
    {
        if ($merchant->status !== 'sandbox') {
            throw new ValidationFailed(
                'KYC can only be submitted while the account is in sandbox.',
                [['field' => 'status', 'message' => 'Current status is '.$merchant->status.'.']],
            );
        }
    }

    private function guardOpenSubmission(Merchant $merchant): void
    {
        $open = KycSubmission::query()
            ->where('merchant_id', $merchant->id)
            ->whereIn('status', ['pending', 'under_review'])
            ->exists();

        if ($open) {
            throw new ValidationFailed(
                'A submission is already pending review.',
                [['field' => 'submission', 'message' => 'Wait for the current submission to be resolved.']],
            );
        }
    }
}
