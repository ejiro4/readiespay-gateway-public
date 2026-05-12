<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class MerchantProfileTest extends TestCase
{
    use RefreshDatabase;

    private function setupOwner(): array
    {
        $merchant = Merchant::create([
            'type' => 'developer',
            'status' => 'sandbox',
            'business_name' => 'Acme Ltd',
        ]);
        $owner = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'owner@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);
        $token = $owner->createToken('dashboard')->plainTextToken;

        return [$merchant, $owner, $token];
    }

    public function test_show_returns_current_profile(): void
    {
        [$merchant, , $token] = $this->setupOwner();

        $this->withToken($token)->getJson('/api/v1/merchant/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $merchant->id)
            ->assertJsonPath('data.business_name', 'Acme Ltd')
            ->assertJsonPath('data.type', 'developer')
            ->assertJsonPath('data.status', 'sandbox')
            ->assertJsonStructure(['data' => ['editable_fields']]);
    }

    public function test_patch_updates_allowed_fields(): void
    {
        [$merchant, , $token] = $this->setupOwner();

        $response = $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'business_name' => 'Acme Nigeria Ltd',
            'industry_mcc' => '5411',
            'website' => 'https://acme.ng',
            'support_email' => 'help@acme.ng',
            'support_phone' => '+2348031234567',
            'expected_volume_band' => '5m_50m',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.business_name', 'Acme Nigeria Ltd')
            ->assertJsonPath('data.industry_mcc', '5411')
            ->assertJsonPath('data.website', 'https://acme.ng')
            ->assertJsonPath('data.support_email', 'help@acme.ng')
            ->assertJsonPath('data.support_phone', '+2348031234567')
            ->assertJsonPath('data.expected_volume_band', '5m_50m');

        $merchant->refresh();
        $this->assertSame('Acme Nigeria Ltd', $merchant->business_name);
    }

    public function test_patch_ignores_unknown_and_readonly_fields(): void
    {
        [$merchant, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'status' => 'live',
            'kyc_tier_current' => 'tier3',
            'business_name' => 'Renamed',
        ])->assertStatus(200)
          ->assertJsonPath('data.status', 'sandbox')
          ->assertJsonPath('data.business_name', 'Renamed');

        $merchant->refresh();
        $this->assertSame('sandbox', $merchant->status);
    }

    public function test_patch_updates_business_type_in_sandbox(): void
    {
        [$merchant, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'type' => 'sole_prop',
        ])->assertStatus(200)
          ->assertJsonPath('data.type', 'sole_prop');

        $merchant->refresh();
        $this->assertSame('sole_prop', $merchant->type);
    }

    public function test_patch_rejects_non_self_service_types(): void
    {
        [, , $token] = $this->setupOwner();

        foreach (['mda', 'bank'] as $type) {
            $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
                'type' => $type,
            ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
        }
    }

    public function test_patch_rejects_type_change_outside_sandbox(): void
    {
        [$merchant, , $token] = $this->setupOwner();
        $merchant->forceFill(['status' => 'live'])->save();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'type' => 'ltd',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');

        $merchant->refresh();
        $this->assertSame('developer', $merchant->type);
    }

    public function test_editable_fields_include_type_in_sandbox(): void
    {
        [, , $token] = $this->setupOwner();

        $fields = $this->withToken($token)->getJson('/api/v1/merchant/profile')
            ->assertStatus(200)
            ->json('data.editable_fields');
        $this->assertContains('type', $fields);
    }

    public function test_editable_fields_exclude_type_when_live(): void
    {
        $merchant = Merchant::create([
            'type' => 'sole_prop',
            'status' => 'live',
            'business_name' => 'Acme Ltd',
        ]);
        $owner = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'live@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);
        $token = $owner->createToken('dashboard')->plainTextToken;

        $data = $this->withToken($token)->getJson('/api/v1/merchant/profile')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('live', $data['status']);
        $this->assertNotContains('type', $data['editable_fields']);
    }

    public function test_patch_partial_preserves_other_fields(): void
    {
        [$merchant, , $token] = $this->setupOwner();
        $merchant->forceFill([
            'website' => 'https://old.example.com',
            'support_email' => 'old@acme.ng',
        ])->save();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'support_email' => 'new@acme.ng',
        ])->assertStatus(200)
          ->assertJsonPath('data.website', 'https://old.example.com')
          ->assertJsonPath('data.support_email', 'new@acme.ng');
    }

    public function test_patch_rejects_non_https_website(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'website' => 'http://insecure.example.com',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_patch_rejects_bad_mcc(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'industry_mcc' => '54',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_patch_rejects_bad_phone(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'support_phone' => 'not-a-phone',
        ])->assertStatus(422);
    }

    public function test_patch_rejects_unknown_volume_band(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->patchJson('/api/v1/merchant/profile', [
            'expected_volume_band' => 'gigantic',
        ])->assertStatus(422);
    }

    public function test_non_owner_cannot_patch(): void
    {
        [$merchant, , ] = $this->setupOwner();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;

        $this->withToken($devToken)->patchJson('/api/v1/merchant/profile', [
            'business_name' => 'Sneaky',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_non_owner_can_read(): void
    {
        [$merchant, , ] = $this->setupOwner();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;

        $this->withToken($devToken)->getJson('/api/v1/merchant/profile')
            ->assertStatus(200);
    }
}
