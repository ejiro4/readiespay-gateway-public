<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Uid\Ulid;
use Tests\TestCase;

final class SandboxForceSettleTest extends TestCase
{
    use RefreshDatabase;
    use SandboxTestHelpers;

    private function makePending(int $merchantId, string $plannedKind = 'success', ?string $errorCode = null): Transaction
    {
        return Transaction::create([
            'reference' => (string) new Ulid(),
            'type' => 'payment',
            'status' => 'pending',
            'merchant_id' => $merchantId,
            'rail' => 'nip',
            'mode' => 'sandbox',
            'gross_amount_minor' => 250000,
            'fee_amount_minor' => 0,
            'net_amount_minor' => 250000,
            'currency' => 'NGN',
            'customer_email' => 'buyer@example.com',
            'settings_snapshot' => [
                'sandbox' => [
                    'planned_kind' => $plannedKind,
                    'planned_error_code' => $errorCode,
                ],
            ],
        ]);
    }

    public function test_force_settle_flips_pending_charge_to_success(): void
    {
        Http::fake();
        [$merchant, $token] = $this->setupSandboxMerchant();
        $tx = $this->makePending($merchant->id, 'success');

        $this->withToken($token)
            ->postJson("/api/v1/sandbox/transactions/{$tx->reference}/settle")
            ->assertStatus(200)
            ->assertJsonPath('reference', $tx->reference)
            ->assertJsonPath('status', 'success');

        $this->assertSame('success', $tx->fresh()->status);
    }

    public function test_force_settle_flips_pending_charge_to_failed_with_error_code(): void
    {
        Http::fake();
        [$merchant, $token] = $this->setupSandboxMerchant();
        $tx = $this->makePending($merchant->id, 'failed', 'insufficient_funds');

        $this->withToken($token)
            ->postJson("/api/v1/sandbox/transactions/{$tx->reference}/settle")
            ->assertStatus(200)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'insufficient_funds');
    }

    public function test_force_settle_is_idempotent_on_terminal_charges(): void
    {
        Http::fake();
        [$merchant, $token] = $this->setupSandboxMerchant();
        $tx = $this->makePending($merchant->id, 'success');
        $tx->forceFill(['status' => 'success', 'posted_at' => now()])->save();

        $this->withToken($token)
            ->postJson("/api/v1/sandbox/transactions/{$tx->reference}/settle")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_force_settle_rejects_non_owner(): void
    {
        [$merchantA] = $this->setupSandboxMerchant();
        [, $tokenB] = $this->setupSandboxMerchant();
        $tx = $this->makePending($merchantA->id);

        $this->withToken($tokenB)
            ->postJson("/api/v1/sandbox/transactions/{$tx->reference}/settle")
            ->assertStatus(404)
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_force_settle_rejects_live_keys(): void
    {
        [, $liveToken] = $this->setupLiveMerchant();

        $this->withToken($liveToken)
            ->postJson('/api/v1/sandbox/transactions/anything/settle')
            ->assertStatus(503)
            ->assertJsonPath('code', 'LIVE_MODE_UNAVAILABLE');
    }
}
