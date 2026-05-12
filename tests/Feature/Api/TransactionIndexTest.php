<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Ledger\Models\Transaction;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Support\Ulid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class TransactionIndexTest extends TestCase
{
    use RefreshDatabase;

    private function setupMerchantAndToken(): array
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'owner@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'accepted_tos_at' => now(),
        ]);

        $token = $user->createToken('dashboard')->plainTextToken;

        return [$merchant, $user, $token];
    }

    private function makeTransaction(int $merchantId, array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'reference' => Ulid::generate(),
            'type' => 'payment',
            'status' => 'posted',
            'merchant_id' => $merchantId,
            'rail' => 'card',
            'gross_amount_minor' => 500000,
            'fee_amount_minor' => 7500,
            'net_amount_minor' => 492500,
            'currency' => 'NGN',
            'customer_email' => 'customer@example.com',
            'customer_name' => 'Jane Customer',
            'posted_at' => now(),
        ], $overrides));
    }

    public function test_unauthenticated_list_returns_401(): void
    {
        $this->getJson('/api/v1/transactions')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_list_returns_only_current_merchant_transactions(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);

        $this->makeTransaction($merchant->id);
        $this->makeTransaction($merchant->id);
        $this->makeTransaction($other->id);

        $response = $this->withToken($token)->getJson('/api/v1/transactions');

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonCount(2, 'data');
    }

    public function test_list_paginates(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        for ($i = 0; $i < 7; $i++) {
            $this->makeTransaction($merchant->id);
        }

        $this->withToken($token)->getJson('/api/v1/transactions?page=1&limit=3')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 7)
            ->assertJsonPath('meta.limit', 3)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonCount(3, 'data');

        $this->withToken($token)->getJson('/api/v1/transactions?page=3&limit=3')
            ->assertStatus(200)
            ->assertJsonPath('meta.page', 3)
            ->assertJsonCount(1, 'data');
    }

    public function test_list_filters_by_status(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $this->makeTransaction($merchant->id, ['status' => 'posted']);
        $this->makeTransaction($merchant->id, ['status' => 'failed']);
        $this->makeTransaction($merchant->id, ['status' => 'failed']);

        $this->withToken($token)->getJson('/api/v1/transactions?status=failed')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_list_filters_by_rail_and_channel_alias(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $this->makeTransaction($merchant->id, ['rail' => 'card']);
        $this->makeTransaction($merchant->id, ['rail' => 'nip']);

        $this->withToken($token)->getJson('/api/v1/transactions?rail=nip')
            ->assertStatus(200)->assertJsonPath('meta.total', 1);

        $this->withToken($token)->getJson('/api/v1/transactions?channel=card')
            ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_list_filters_by_customer_email_case_insensitive(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $this->makeTransaction($merchant->id, ['customer_email' => 'alice@example.com']);
        $this->makeTransaction($merchant->id, ['customer_email' => 'bob@example.com']);

        $this->withToken($token)->getJson('/api/v1/transactions?customer_email=ALICE@example.com')
            ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_list_filters_by_reference_prefix(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $this->makeTransaction($merchant->id, ['reference' => 'RP01AAAAAAAAAAAAAAAAAAAAAA']);
        $this->makeTransaction($merchant->id, ['reference' => 'RP01BBBBBBBBBBBBBBBBBBBBBB']);

        $this->withToken($token)->getJson('/api/v1/transactions?reference=RP01A')
            ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_list_filters_by_date_range(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();

        $this->makeTransaction($merchant->id, ['created_at' => '2026-01-15 10:00:00']);
        $this->makeTransaction($merchant->id, ['created_at' => '2026-03-15 10:00:00']);
        $this->makeTransaction($merchant->id, ['created_at' => '2026-05-15 10:00:00']);

        $this->withToken($token)->getJson('/api/v1/transactions?date_from=2026-02-01&date_to=2026-04-01')
            ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_show_returns_transaction_for_owner(): void
    {
        [$merchant, , $token] = $this->setupMerchantAndToken();
        $tx = $this->makeTransaction($merchant->id);

        $this->withToken($token)->getJson("/api/v1/transactions/{$tx->reference}")
            ->assertStatus(200)
            ->assertJsonPath('data.reference', $tx->reference)
            ->assertJsonPath('data.gross.amount_minor', 500000)
            ->assertJsonPath('data.gross.currency', 'NGN');
    }

    public function test_show_404s_for_foreign_merchant_transaction(): void
    {
        [, , $token] = $this->setupMerchantAndToken();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $foreign = $this->makeTransaction($other->id);

        $this->withToken($token)->getJson("/api/v1/transactions/{$foreign->reference}")
            ->assertStatus(404)
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_show_without_auth_returns_401(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $tx = $this->makeTransaction($merchant->id);

        $this->getJson("/api/v1/transactions/{$tx->reference}")
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_list_invalid_filter_returns_422(): void
    {
        [, , $token] = $this->setupMerchantAndToken();

        $this->withToken($token)->getJson('/api/v1/transactions?status=bogus')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }
}
