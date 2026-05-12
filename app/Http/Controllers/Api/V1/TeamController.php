<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\InviteUserRequest;
use App\Http\Resources\V1\MerchantUserResource;
use App\Notifications\MerchantUserInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $users = MerchantUser::query()
            ->where('merchant_id', $user->merchant_id)
            ->orderBy('id')
            ->get();

        return new JsonResponse([
            'data' => MerchantUserResource::collection($users)->toArray($request),
        ]);
    }

    public function store(InviteUserRequest $request): JsonResponse
    {
        $inviter = $this->requireUser($request);
        $this->requireOwner($inviter);

        $validated = $request->validated();

        $invited = DB::transaction(function () use ($inviter, $validated) {
            /** @var MerchantUser $invited */
            $invited = MerchantUser::create([
                'merchant_id' => $inviter->merchant_id,
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => Str::random(48), // unusable until they set it via invite link
                'role' => $validated['role'],
                'email_verified_at' => now(), // invite link proves email ownership
                'accepted_tos_at' => now(),
            ]);

            $token = Password::broker()->createToken($invited);
            $invited->notify(new MerchantUserInvitation(
                token: $token,
                merchant: $inviter->merchant,
                inviterEmail: $inviter->email,
            ));

            return $invited;
        });

        return new JsonResponse([
            'data' => (new MerchantUserResource($invited))->toArray($request),
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $actor = $this->requireUser($request);
        $this->requireOwner($actor);

        if ($actor->id === $id) {
            throw new ValidationFailed(
                'You cannot disable your own account.',
                [['field' => 'id', 'message' => 'Cannot disable self.']],
            );
        }

        $target = MerchantUser::query()
            ->where('merchant_id', $actor->merchant_id)
            ->where('id', $id)
            ->first();

        if ($target === null) {
            throw new NotFound('Team member not found.');
        }

        if ($target->role === 'owner') {
            $otherActiveOwners = MerchantUser::query()
                ->where('merchant_id', $actor->merchant_id)
                ->where('role', 'owner')
                ->whereNull('disabled_at')
                ->where('id', '!=', $target->id)
                ->count();

            if ($otherActiveOwners === 0) {
                throw new ValidationFailed(
                    'Cannot disable the last active owner. Promote another user to owner first.',
                    [['field' => 'id', 'message' => 'Last active owner.']],
                );
            }
        }

        DB::transaction(function () use ($target) {
            $target->forceFill(['disabled_at' => now()])->save();
            $target->tokens()->delete();
        });

        return new JsonResponse([
            'data' => (new MerchantUserResource($target->fresh()))->toArray(request()),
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
            throw new Forbidden('Only owners can manage the team.');
        }
    }
}
