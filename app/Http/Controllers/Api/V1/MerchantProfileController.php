<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\UpdateMerchantProfileRequest;
use App\Http\Resources\V1\MerchantProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MerchantProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        return new JsonResponse([
            'data' => (new MerchantProfileResource($user->merchant))->toArray($request),
        ]);
    }

    public function update(UpdateMerchantProfileRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        /** @var Merchant $merchant */
        $merchant = $user->merchant;
        $validated = $request->validated();

        // Only touch keys the caller actually sent — empty string is meaningful
        // (clears the field); missing keys should not overwrite existing values.
        if ($validated !== []) {
            $merchant->forceFill($validated)->save();
            $merchant->refresh();
        }

        return new JsonResponse([
            'data' => (new MerchantProfileResource($merchant))->toArray($request),
        ]);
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
            throw new Forbidden('Only owners can update the merchant profile.');
        }
    }
}
