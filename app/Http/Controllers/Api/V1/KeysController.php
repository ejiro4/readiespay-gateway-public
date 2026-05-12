<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\Services\ApiKeyIssuer;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ApiKeyListResource;
use App\Http\Resources\V1\ApiKeyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class KeysController extends Controller
{
    public function __construct(private readonly ApiKeyIssuer $issuer)
    {
    }

    public function listTest(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $keys = ApiKey::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('environment', 'sandbox')
            ->whereNull('revoked_at')
            ->orderBy('key_type')
            ->get();

        return new JsonResponse([
            'environment' => 'test',
            'data' => ApiKeyListResource::collection($keys)->toArray($request),
        ]);
    }

    public function listLive(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $keys = ApiKey::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('environment', 'live')
            ->whereNull('revoked_at')
            ->orderBy('key_type')
            ->get();

        $merchant = $user->merchant;

        return new JsonResponse([
            'environment' => 'live',
            'data' => ApiKeyListResource::collection($keys)->toArray($request),
            'activation' => [
                'merchant_status' => $merchant->status,
                'requested_at' => $merchant->live_activation_requested_at?->toIso8601String(),
            ],
        ]);
    }

    public function rotate(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $key = ApiKey::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('id', $id)
            ->whereNull('revoked_at')
            ->first();

        if ($key === null) {
            throw new NotFound('API key not found.');
        }

        $fresh = DB::transaction(function () use ($key) {
            $key->forceFill(['revoked_at' => now()])->save();

            return $this->issuer->issue(
                merchantId: (int) $key->merchant_id,
                environment: (string) $key->environment,
                keyType: (string) $key->key_type,
                name: $key->name,
            );
        });

        return new JsonResponse([
            'data' => (new ApiKeyResource($fresh))->toArray($request),
        ], 201);
    }

    public function requestLive(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $merchant = $user->merchant;

        if ($merchant->status === 'live') {
            throw new ValidationFailed(
                'Your account is already live.',
                [['field' => 'status', 'message' => 'Already live.']],
            );
        }

        if ($merchant->status === 'under_review') {
            throw new ValidationFailed(
                'A live activation review is already in progress.',
                [['field' => 'status', 'message' => 'Already under review.']],
            );
        }

        if (! in_array($merchant->status, ['sandbox'], true)) {
            throw new ValidationFailed(
                sprintf('Cannot request live activation from status "%s".', $merchant->status),
                [['field' => 'status', 'message' => 'Merchant not eligible.']],
            );
        }

        if ($merchant->type === 'developer') {
            throw new ValidationFailed(
                'Pick a business type before requesting live activation.',
                [['field' => 'type', 'message' => 'Developer accounts stay in sandbox until a real business type is selected.']],
            );
        }

        $hasReviewableSubmission = KycSubmission::query()
            ->where('merchant_id', $merchant->id)
            ->whereIn('status', ['pending', 'under_review', 'approved', 'needs_corrections'])
            ->exists();

        if (! $hasReviewableSubmission) {
            throw new ValidationFailed(
                'Submit your KYC documents before requesting live activation.',
                [['field' => 'kyc', 'message' => 'No KYC submission found. Complete onboarding first.']],
            );
        }

        $merchant->forceFill([
            'status' => 'under_review',
            'live_activation_requested_at' => now(),
        ])->save();

        return new JsonResponse([
            'status' => 'ok',
            'message' => 'Live activation requested. You will be notified after review.',
            'merchant' => [
                'id' => $merchant->id,
                'status' => $merchant->status,
                'live_activation_requested_at' => $merchant->live_activation_requested_at?->toIso8601String(),
            ],
        ], 202);
    }

    private function requireUser(Request $request): MerchantUser
    {
        $user = $request->user();
        if (! $user instanceof MerchantUser || $user->merchant_id === null) {
            throw new NotFound('Merchant context missing.');
        }

        return $user;
    }

    private function requireOwner(MerchantUser $user): void
    {
        if (! $user->isOwner()) {
            throw new Forbidden('Only owners can manage API keys.');
        }
    }
}
