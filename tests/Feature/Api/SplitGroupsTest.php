<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantSettlementAccount;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Splits\Models\SplitGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class SplitGroupsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0:Merchant,1:MerchantUser,2:string,3:int,4:int}
     */
    private function setupWithAccounts(): array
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

        $a = MerchantSettlementAccount::create([
            'merchant_id' => $merchant->id,
            'bank_code' => '057', 'nuban' => '0123456789',
            'account_name' => 'Vendor A', 'is_active' => true, 'is_default' => false,
        ]);
        $b = MerchantSettlementAccount::create([
            'merchant_id' => $merchant->id,
            'bank_code' => '058', 'nuban' => '1234567890',
            'account_name' => 'Vendor B', 'is_active' => true, 'is_default' => false,
        ]);

        return [$merchant, $owner, $token, $a->id, $b->id];
    }

    public function test_create_with_two_percentage_entries(): void
    {
        [, , $token, $a, $b] = $this->setupWithAccounts();

        $response = $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Marketplace 30/20',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 3000, 'label' => 'Vendor A'],
                ['subaccount_id' => $b, 'mode' => 'percentage', 'value' => 2000, 'label' => 'Vendor B'],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Marketplace 30/20')
            ->assertJsonPath('data.bearer_type', 'account')
            ->assertJsonCount(2, 'data.entries');
    }

    public function test_entries_over_100_percent_rejected(): void
    {
        [, , $token, $a, $b] = $this->setupWithAccounts();

        $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Overshoot',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 7000, 'label' => null],
                ['subaccount_id' => $b, 'mode' => 'percentage', 'value' => 6000, 'label' => null],
            ],
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_duplicate_subaccount_rejected(): void
    {
        [, , $token, $a] = $this->setupWithAccounts();

        $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Dup',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
            ],
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_foreign_subaccount_rejected(): void
    {
        [, , $token] = $this->setupWithAccounts();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $foreign = MerchantSettlementAccount::create([
            'merchant_id' => $other->id,
            'bank_code' => '057', 'nuban' => '0123456789',
            'account_name' => 'Stranger', 'is_active' => true, 'is_default' => false,
        ]);

        $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Foreign',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $foreign->id, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
            ],
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_update_replaces_entries_atomically(): void
    {
        [, , $token, $a, $b] = $this->setupWithAccounts();

        $id = $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'First',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
                ['subaccount_id' => $b, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
            ],
        ])->json('data.id');

        $this->withToken($token)->patchJson("/api/v1/merchant/split-groups/{$id}", [
            'name' => 'First (renamed)',
            'bearer_type' => 'all',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'flat', 'value' => 50000, 'label' => 'Flat'],
            ],
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'First (renamed)')
          ->assertJsonPath('data.bearer_type', 'all')
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_preview_math_matches_calculator(): void
    {
        [, , $token, $a] = $this->setupWithAccounts();

        $id = $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Simple',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 2000, 'label' => 'Vendor'],
            ],
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/merchant/split-groups/{$id}/preview", [
            'amount_minor' => 1_000_000,
            'fee_minor' => 15_000,
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.merchant.gross_minor', 800_000)
            ->assertJsonPath('data.merchant.net_minor', 785_000)
            ->assertJsonPath('data.lines.0.net_minor', 200_000);
    }

    public function test_non_owner_cannot_create(): void
    {
        [$merchant, , , $a] = $this->setupWithAccounts();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;

        $this->withToken($devToken)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'X',
            'bearer_type' => 'account',
            'entries' => [
                ['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 1000, 'label' => null],
            ],
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_destroy_removes_group(): void
    {
        [, , $token, $a] = $this->setupWithAccounts();

        $id = $this->withToken($token)->postJson('/api/v1/merchant/split-groups', [
            'name' => 'Remove me',
            'bearer_type' => 'account',
            'entries' => [['subaccount_id' => $a, 'mode' => 'percentage', 'value' => 1000, 'label' => null]],
        ])->json('data.id');

        $this->withToken($token)->deleteJson("/api/v1/merchant/split-groups/{$id}")
            ->assertStatus(200);

        $this->assertSame(0, SplitGroup::count());
    }
}
