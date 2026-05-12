<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantSettlementAccount;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Splits\Models\SplitEntry;
use App\Domain\Splits\Models\SplitGroup;
use App\Domain\Splits\SplitCalculator;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreSplitGroupRequest;
use App\Http\Resources\V1\SplitGroupResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SplitGroupsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $groups = SplitGroup::query()
            ->with('entries')
            ->where('merchant_id', $user->merchant_id)
            ->orderByDesc('id')
            ->get();

        return new JsonResponse([
            'data' => SplitGroupResource::collection($groups)->toArray($request),
        ]);
    }

    public function store(StoreSplitGroupRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $validated = $request->validated();
        $this->assertOwnedSubaccounts($user, $validated['entries'], $validated['bearer_subaccount_id'] ?? null);

        $group = DB::transaction(function () use ($user, $validated) {
            /** @var SplitGroup $group */
            $group = SplitGroup::create([
                'merchant_id' => $user->merchant_id,
                'name' => $validated['name'],
                'currency' => $validated['currency'] ?? 'NGN',
                'bearer_type' => $validated['bearer_type'],
                'bearer_subaccount_id' => $validated['bearer_subaccount_id'] ?? null,
            ]);

            foreach ($validated['entries'] as $i => $e) {
                SplitEntry::create([
                    'split_group_id' => $group->id,
                    'subaccount_id' => (int) $e['subaccount_id'],
                    'mode' => $e['mode'],
                    'value' => (int) $e['value'],
                    'label' => $e['label'] ?? null,
                    'sort_order' => $i,
                ]);
            }

            return $group->load('entries');
        });

        return new JsonResponse([
            'data' => (new SplitGroupResource($group))->toArray($request),
        ], 201);
    }

    public function update(StoreSplitGroupRequest $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $group = $this->findOwn($user, $id);
        $validated = $request->validated();
        $this->assertOwnedSubaccounts($user, $validated['entries'], $validated['bearer_subaccount_id'] ?? null);

        $group = DB::transaction(function () use ($group, $validated) {
            $group->forceFill([
                'name' => $validated['name'],
                'currency' => $validated['currency'] ?? $group->currency ?? 'NGN',
                'bearer_type' => $validated['bearer_type'],
                'bearer_subaccount_id' => $validated['bearer_subaccount_id'] ?? null,
            ])->save();

            SplitEntry::where('split_group_id', $group->id)->delete();

            foreach ($validated['entries'] as $i => $e) {
                SplitEntry::create([
                    'split_group_id' => $group->id,
                    'subaccount_id' => (int) $e['subaccount_id'],
                    'mode' => $e['mode'],
                    'value' => (int) $e['value'],
                    'label' => $e['label'] ?? null,
                    'sort_order' => $i,
                ]);
            }

            return $group->load('entries');
        });

        return new JsonResponse([
            'data' => (new SplitGroupResource($group))->toArray($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $group = $this->findOwn($user, $id);
        $group->delete();

        return new JsonResponse(['status' => 'ok']);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $group = $this->findOwn($user, $id);

        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:0'],
            'fee_minor' => ['required', 'integer', 'min:0'],
        ]);

        $group->load('entries');

        $breakdown = SplitCalculator::compute(
            grossMinor: (int) $data['amount_minor'],
            feeMinor: (int) $data['fee_minor'],
            bearerType: (string) $group->bearer_type,
            bearerSubaccountId: $group->bearer_subaccount_id !== null ? (int) $group->bearer_subaccount_id : null,
            entries: $group->entries->map(fn (SplitEntry $e) => [
                'subaccount_id' => (int) $e->subaccount_id,
                'mode' => (string) $e->mode,
                'value' => (int) $e->value,
                'label' => $e->label,
            ])->all(),
        );

        return new JsonResponse(['data' => $breakdown->toArray()]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function assertOwnedSubaccounts(MerchantUser $user, array $entries, ?int $bearerId): void
    {
        $ids = collect($entries)->pluck('subaccount_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        if ($bearerId !== null) {
            $ids[] = $bearerId;
            $ids = array_values(array_unique($ids));
        }

        if ($ids === []) {
            return;
        }

        $foundCount = MerchantSettlementAccount::query()
            ->whereIn('id', $ids)
            ->where('merchant_id', $user->merchant_id)
            ->where('is_active', true)
            ->count();

        if ($foundCount !== count($ids)) {
            throw new ValidationFailed(
                'One or more settlement accounts do not belong to this merchant.',
                [['field' => 'entries', 'message' => 'Unknown or foreign subaccount id.']],
            );
        }
    }

    private function findOwn(MerchantUser $user, int $id): SplitGroup
    {
        $group = SplitGroup::query()
            ->with('entries')
            ->where('merchant_id', $user->merchant_id)
            ->where('id', $id)
            ->first();

        if ($group === null) {
            throw new NotFound('Split group not found.');
        }

        return $group;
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
            throw new Forbidden('Only owners can manage split groups.');
        }
    }
}
