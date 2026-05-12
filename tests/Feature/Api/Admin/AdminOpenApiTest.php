<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Admin;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminOpenApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): string
    {
        $admin = AdminUser::create([
            'email' => 'compliance@readiespay.com',
            'role' => 'compliance',
            'password' => Hash::make('verysecurepassword12345'),
        ]);

        return $admin->createToken('test')->plainTextToken;
    }

    public function test_admin_can_fetch_full_openapi_spec(): void
    {
        $token = $this->makeAdmin();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/openapi');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'openapi',
                'info' => ['title', 'version'],
                'paths',
                'components' => ['schemas'],
            ]);

        $payload = $response->json();
        $this->assertSame('ReadiesPay API', $payload['info']['title']);
        $this->assertArrayHasKey('/admin/kyc-submissions', $payload['paths']);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/admin/openapi')
            ->assertStatus(401);
    }

    public function test_merchant_token_cannot_fetch_admin_spec(): void
    {
        $merchant = Merchant::create([
            'type' => 'sole_prop',
            'status' => 'sandbox',
            'business_name' => 'Test',
        ]);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'owner@test.ng',
            'password' => Hash::make('verysecurepassword12345'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);
        $token = $user->createToken('dashboard')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/openapi')
            ->assertStatus(401);
    }
}
