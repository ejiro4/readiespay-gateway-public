<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InitializeChargeAuthTest extends TestCase
{
    use RefreshDatabase;
    use SandboxTestHelpers;

    private const VALID_BODY = [
        'amount_minor' => 250000,
        'currency' => 'NGN',
        'rail' => 'nip',
        'customer_email' => 'buyer@example.com',
    ];

    public function test_missing_authorization_header_returns_401(): void
    {
        $this->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_invalid_api_key_returns_401(): void
    {
        $this->withToken('sk_test_obviouslynotreal')
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_revoked_key_returns_401(): void
    {
        [, $token] = $this->setupSandboxMerchant();
        $this->revokeKey($token);

        $this->withToken($token)
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(401);
    }

    public function test_publishable_key_is_rejected(): void
    {
        [, $publishableKey] = $this->setupSandboxPublishableKey();

        $this->withToken($publishableKey)
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(401)
            ->assertJsonPath('code', 'INVALID_KEY_TYPE');
    }

    public function test_sanctum_token_is_rejected_on_initialize(): void
    {
        // The endpoint is api-key-only; dashboard tokens must not initialize charges.
        [$merchant] = $this->setupSandboxMerchant();
        $user = \App\Domain\Merchants\Models\MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'owner@acme.ng',
            'password' => \Illuminate\Support\Facades\Hash::make('hunter2hunter2'),
            'accepted_tos_at' => now(),
        ]);
        $sanctumToken = $user->createToken('dashboard')->plainTextToken;

        $this->withToken($sanctumToken)
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_live_key_returns_503_live_mode_unavailable(): void
    {
        [, $liveToken] = $this->setupLiveMerchant();

        $this->withToken($liveToken)
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(503)
            ->assertJsonPath('code', 'LIVE_MODE_UNAVAILABLE');
    }

    public function test_sandbox_key_succeeds(): void
    {
        [, $token] = $this->setupSandboxMerchant();

        $response = $this->withToken($token)
            ->postJson('/api/v1/transactions/initialize', self::VALID_BODY)
            ->assertStatus(201)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('rail', 'nip');

        $this->assertNotEmpty($response->json('reference'));
    }
}
