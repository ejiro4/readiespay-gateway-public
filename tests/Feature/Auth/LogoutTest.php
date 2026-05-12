<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_revokes_the_calling_token(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $plain = $user->createToken('dashboard')->plainTextToken;
        $this->assertSame(1, PersonalAccessToken::count());

        $this->withToken($plain)->postJson('/api/v1/auth/logout')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_logout_without_token_returns_401(): void
    {
        $this->postJson('/api/v1/auth/logout')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_logout_with_invalid_token_returns_401(): void
    {
        $this->withToken('99|thisisnotarealtoken')
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_logout_does_not_revoke_other_user_tokens(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $tokenA = $user->createToken('dashboard')->plainTextToken;
        $user->createToken('mobile');

        $this->withToken($tokenA)->postJson('/api/v1/auth/logout')->assertStatus(200);

        $this->assertSame(1, PersonalAccessToken::count());
    }
}
