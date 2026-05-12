<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\Services\MerchantSignup;
use App\Exceptions\Api\InvalidCredentials;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ForgotPasswordRequest;
use App\Http\Requests\V1\LoginRequest;
use App\Http\Requests\V1\ResetPasswordRequest;
use App\Http\Requests\V1\SignupRequest;
use App\Http\Resources\V1\ApiKeyResource;
use App\Http\Resources\V1\MerchantResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class AuthController extends Controller
{
    public function __construct(private readonly MerchantSignup $signup)
    {
    }

    public function signup(SignupRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->signup->signup(
            email: $validated['email'],
            password: $validated['password'],
            acceptedTos: (bool) $validated['accepted_tos'],
        );

        return new JsonResponse([
            'status' => 'ok',
            'merchant' => new MerchantResource($result->merchant),
            'user' => $this->userPayload($result->user),
            'api_keys' => ApiKeyResource::collection($result->apiKeys),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = MerchantUser::where('email', Str::lower($validated['email']))->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            throw new InvalidCredentials('The email or password is incorrect.');
        }

        if ($user->isDisabled()) {
            throw new InvalidCredentials('This account has been disabled. Contact the account owner.');
        }

        $token = $user->createToken('dashboard')->plainTextToken;

        return new JsonResponse([
            'token' => $token,
            'user' => $this->userPayload($user),
            'merchant' => new MerchantResource($user->merchant),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        return new JsonResponse(['status' => 'ok']);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink(['email' => Str::lower($request->validated()['email'])]);

        return new JsonResponse([
            'status' => 'ok',
            'message' => 'If an account exists for that email, a reset link has been sent.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['email'] = Str::lower($data['email']);
        $data['password_confirmation'] = $request->input('password_confirmation');

        $status = Password::reset($data, function (MerchantUser $user, string $password) {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw new ValidationFailed(
                $this->translateResetStatus($status),
                [['field' => 'token', 'message' => $this->translateResetStatus($status)]],
            );
        }

        return new JsonResponse([
            'status' => 'ok',
            'message' => 'Password updated.',
        ]);
    }

    /**
     * @return array{id: int, name: string|null, email: string, role: string, email_verified_at: ?string}
     */
    private function userPayload(MerchantUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role ?? 'owner',
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
        ];
    }

    private function translateResetStatus(string $status): string
    {
        return match ($status) {
            Password::INVALID_TOKEN => 'The reset link is invalid or has expired.',
            Password::INVALID_USER => 'We could not find a matching account for that email.',
            default => 'Unable to reset password.',
        };
    }
}
