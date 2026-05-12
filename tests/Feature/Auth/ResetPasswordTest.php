<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_with_valid_token_sets_new_password_and_revokes_tokens(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('original password here'),
            'accepted_tos_at' => now(),
        ]);

        $user->createToken('dashboard');
        $user->createToken('mobile');
        $this->assertSame(2, PersonalAccessToken::count());

        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'jane@acme.ng',
            'token' => $token,
            'password' => 'brand new password value',
            'password_confirmation' => 'brand new password value',
        ])->assertStatus(200)->assertJsonPath('status', 'ok');

        $user->refresh();
        $this->assertTrue(Hash::check('brand new password value', $user->password));
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_reset_with_invalid_token_returns_422(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('original password here'),
            'accepted_tos_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'jane@acme.ng',
            'token' => 'not-a-real-token',
            'password' => 'brand new password value',
            'password_confirmation' => 'brand new password value',
        ])->assertStatus(422)
          ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_reset_with_unknown_email_returns_422(): void
    {
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'nobody@acme.ng',
            'token' => 'any-token',
            'password' => 'brand new password value',
            'password_confirmation' => 'brand new password value',
        ])->assertStatus(422)
          ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_reset_password_must_match_confirmation(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('original password here'),
            'accepted_tos_at' => now(),
        ]);

        $token = Password::createToken($user);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'jane@acme.ng',
            'token' => $token,
            'password' => 'brand new password value',
            'password_confirmation' => 'different value here',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }
}
