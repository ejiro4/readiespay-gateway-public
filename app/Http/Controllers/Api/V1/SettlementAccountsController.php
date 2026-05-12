<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantSettlementAccount;
use App\Domain\Merchants\Models\MerchantUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreSettlementAccountRequest;
use App\Http\Resources\V1\SettlementAccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SettlementAccountsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $accounts = MerchantSettlementAccount::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return new JsonResponse([
            'data' => SettlementAccountResource::collection($accounts)->toArray($request),
        ]);
    }

    public function store(StoreSettlementAccountRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $validated = $request->validated();

        $account = DB::transaction(function () use ($user, $validated) {
            $existing = MerchantSettlementAccount::query()
                ->where('merchant_id', $user->merchant_id)
                ->where('is_active', true)
                ->count();

            $markDefault = (bool) ($validated['is_default'] ?? false);
            if ($existing === 0) {
                // First account is automatically the default.
                $markDefault = true;
            }

            if ($markDefault) {
                MerchantSettlementAccount::query()
                    ->where('merchant_id', $user->merchant_id)
                    ->update(['is_default' => false]);
            }

            // NIBSS name-enquiry is a stub until creds are wired. For now we trust the
            // supplied account_name and record a `verified_at` if the caller provided one.
            // TODO(nibss): replace with real name-enquiry call and compare-on-match.
            return MerchantSettlementAccount::create([
                'merchant_id' => $user->merchant_id,
                'bank_code' => $validated['bank_code'],
                'bank_name' => $validated['bank_name'] ?? null,
                'nuban' => $validated['nuban'],
                'account_name' => $validated['account_name'] ?? 'Unverified (pending NIBSS)',
                'label' => $validated['label'] ?? null,
                'is_default' => $markDefault,
                'is_active' => true,
                'verified_at' => null,
                'verified_via' => null,
            ]);
        });

        return new JsonResponse([
            'data' => (new SettlementAccountResource($account))->toArray($request),
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $account = MerchantSettlementAccount::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('id', $id)
            ->where('is_active', true)
            ->first();

        if ($account === null) {
            throw new NotFound('Settlement account not found.');
        }

        if ($account->is_default) {
            $otherActive = MerchantSettlementAccount::query()
                ->where('merchant_id', $user->merchant_id)
                ->where('id', '!=', $account->id)
                ->where('is_active', true)
                ->exists();

            if ($otherActive) {
                throw new ValidationFailed(
                    'Promote another account to default before removing this one.',
                    [['field' => 'id', 'message' => 'Cannot remove the default account while others exist.']],
                );
            }
        }

        $account->forceFill(['is_active' => false, 'is_default' => false])->save();

        return new JsonResponse(['status' => 'ok']);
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
            throw new Forbidden('Only owners can manage settlement accounts.');
        }
    }
}
