<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Admin\Models\AdminUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\InvalidCredentials;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AdminAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);

        /** @var AdminUser|null $admin */
        $admin = AdminUser::where('email', strtolower($validated['email']))->first();

        if ($admin === null || ! Hash::check($validated['password'], $admin->password)) {
            throw new InvalidCredentials('The email or password is incorrect.');
        }

        if ($admin->isDisabled()) {
            throw new Forbidden('This admin account is disabled.');
        }

        $admin->forceFill(['last_login_at' => now()])->save();

        $token = $admin->createToken('admin-console')->plainTextToken;

        return new JsonResponse([
            'token' => $token,
            'admin' => [
                'id' => $admin->id,
                'email' => $admin->email,
                'name' => $admin->name,
                'role' => $admin->role,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $admin = $request->user();
        if ($admin instanceof AdminUser && $admin->currentAccessToken()) {
            $admin->currentAccessToken()->delete();
        }

        return new JsonResponse(['status' => 'ok']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        return new JsonResponse([
            'data' => [
                'id' => $admin->id,
                'email' => $admin->email,
                'name' => $admin->name,
                'role' => $admin->role,
                'last_login_at' => $admin->last_login_at?->toIso8601String(),
            ],
        ]);
    }
}
