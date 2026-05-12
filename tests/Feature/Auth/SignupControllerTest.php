<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class SignupControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_happy_path_creates_merchant_user_and_two_sandbox_keys(): void
    {
        $response = $this->postJson('/api/v1/auth/signup', [
            'email' => 'dev@example.com',
            'password' => 'hunter2hunter2',
            'accepted_tos' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('merchant.type', 'developer')
            ->assertJsonPath('merchant.status', 'sandbox')
            ->assertJsonPath('user.email', 'dev@example.com')
            ->assertJsonCount(2, 'api_keys');

        $this->assertSame(1, Merchant::count());
        $this->assertSame(1, MerchantUser::count());
        $this->assertSame(2, ApiKey::count());

        $user = MerchantUser::firstOrFail();
        $this->assertTrue(Hash::check('hunter2hunter2', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->accepted_tos_at);

        $keys = $response->json('api_keys');
        $publishable = collect($keys)->firstWhere('type', 'publishable');
        $secret = collect($keys)->firstWhere('type', 'secret');

        $this->assertStringStartsWith('pk_test_', $publishable['key']);
        $this->assertStringStartsWith('sk_test_', $secret['key']);
        $this->assertSame('sandbox', $publishable['environment']);
        $this->assertSame('sandbox', $secret['environment']);

        $dbPub = ApiKey::where('key_type', 'publishable')->firstOrFail();
        $this->assertSame(hash('sha256', $publishable['key']), $dbPub->key_hash);
        $this->assertSame(substr($publishable['key'], -4), $dbPub->last_four);
    }

    public function test_short_password_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/auth/signup', [
            'email' => 'dev@example.com',
            'password' => 'short',
            'accepted_tos' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->assertContains('password', array_column($response->json('details'), 'field'));
        $this->assertSame(0, MerchantUser::count());
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/signup', [
            'email' => 'dev@example.com',
            'password' => 'hunter2hunter2',
            'accepted_tos' => true,
        ])->assertStatus(201);

        $response = $this->postJson('/api/v1/auth/signup', [
            'email' => 'dev@example.com',
            'password' => 'differentpassword',
            'accepted_tos' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->assertContains('email', array_column($response->json('details'), 'field'));
        $this->assertSame(1, MerchantUser::count());
    }

    public function test_tos_must_be_accepted(): void
    {
        $response = $this->postJson('/api/v1/auth/signup', [
            'email' => 'dev@example.com',
            'password' => 'hunter2hunter2',
            'accepted_tos' => false,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->assertContains('accepted_tos', array_column($response->json('details'), 'field'));
        $this->assertSame(0, MerchantUser::count());
    }
}
