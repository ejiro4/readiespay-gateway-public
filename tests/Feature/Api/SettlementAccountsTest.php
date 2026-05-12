<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantSettlementAccount;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class SettlementAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function setupOwner(): array
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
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

    public function test_index_starts_empty_and_lists_created(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->getJson('/api/v1/merchant/settlement-accounts')
            ->assertStatus(200)->assertJsonCount(0, 'data');

        $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '0123456789',
            'bank_code' => '057',
            'bank_name' => 'Zenith Bank',
            'account_name' => 'Acme Ltd',
            'label' => 'Main',
        ])->assertStatus(201)->assertJsonPath('data.is_default', true);

        $this->withToken($token)->getJson('/api/v1/merchant/settlement-accounts')
            ->assertStatus(200)->assertJsonCount(1, 'data');
    }

    public function test_first_account_is_auto_default_second_is_not(): void
    {
        [, , $token] = $this->setupOwner();

        $first = $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '0123456789', 'bank_code' => '057',
        ])->assertStatus(201)->assertJsonPath('data.is_default', true);

        $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '1234567890', 'bank_code' => '058',
        ])->assertStatus(201)->assertJsonPath('data.is_default', false);
    }

    public function test_setting_is_default_demotes_previous_default(): void
    {
        [, , $token] = $this->setupOwner();

        $a = $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '0123456789', 'bank_code' => '057',
        ])->json('data.id');

        $b = $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '1234567890', 'bank_code' => '058',
            'is_default' => true,
        ])->json('data.id');

        $this->assertFalse((bool) MerchantSettlementAccount::find($a)->is_default);
        $this->assertTrue((bool) MerchantSettlementAccount::find($b)->is_default);
    }

    public function test_cannot_remove_default_while_others_exist(): void
    {
        [, , $token] = $this->setupOwner();

        $default = $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '0123456789', 'bank_code' => '057',
        ])->json('data.id');

        $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '1234567890', 'bank_code' => '058',
        ])->assertStatus(201);

        $this->withToken($token)->deleteJson("/api/v1/merchant/settlement-accounts/{$default}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_non_owner_cannot_create(): void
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

        $this->withToken($devToken)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '0123456789', 'bank_code' => '057',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_invalid_nuban_returns_422(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->postJson('/api/v1/merchant/settlement-accounts', [
            'nuban' => '123', 'bank_code' => '057',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }
}
