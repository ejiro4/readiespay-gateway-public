<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token_and_user(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'jane@acme.ng',
            'password' => 'correct horse battery staple',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role'], 'merchant' => ['id', 'type', 'status']])
            ->assertJsonPath('user.email', 'jane@acme.ng')
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('merchant.id', $merchant->id);

        $this->assertIsString($response->json('token'));
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_login_case_insensitive_email(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'Jane@Acme.NG',
            'password' => 'correct horse battery staple',
        ])->assertStatus(200);
    }

    public function test_login_wrong_password_returns_401(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'jane@acme.ng',
            'password' => 'wrong password',
        ])->assertStatus(401)
          ->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_login_unknown_email_returns_401(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@acme.ng',
            'password' => 'anything at all',
        ])->assertStatus(401)
          ->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_login_missing_fields_returns_422(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $fields = array_column($response->json('details'), 'field');
        $this->assertContains('email', $fields);
        $this->assertContains('password', $fields);
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'nobody@acme.ng',
                'password' => 'wrong',
            ]);
        }

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@acme.ng',
            'password' => 'wrong',
        ]);

        $response->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');

        $this->assertNotNull($response->headers->get('Retry-After'));
    }
}
