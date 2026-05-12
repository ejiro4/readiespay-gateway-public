<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use App\Domain\Merchants\Models\MerchantWebhook;
use App\Jobs\DispatchSandboxChargeWebhook;
use App\Support\CanonicalJson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InitializeChargeNipTest extends TestCase
{
    use RefreshDatabase;
    use SandboxTestHelpers;

    private function postNip(string $token, int $amountMinor): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => $amountMinor,
            'currency' => 'NGN',
            'rail' => 'nip',
            'customer_email' => 'buyer@example.com',
            'customer_name' => 'Aisha Bello',
        ]);
    }

    public function test_initialize_returns_pending_with_virtual_account(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $response = $this->postNip($token, 250000)
            ->assertStatus(201)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('rail', 'nip')
            ->assertJsonPath('virtual_account.bank_name', 'Readies Sandbox Bank')
            ->assertJsonPath('virtual_account.bank_code', '999998')
            ->assertJsonPath('virtual_account.expected_amount.amount_minor', 250000);

        $reference = $response->json('reference');
        $this->assertNotEmpty($reference);

        Bus::assertDispatched(DispatchSandboxChargeWebhook::class, function ($job) use ($reference) {
            $tx = Transaction::find($job->transactionId);

            return $tx !== null && $tx->reference === $reference && $job->outcomeKind === 'success';
        });
    }

    public function test_magic_amount_for_insufficient_funds_dispatches_failed_webhook(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $this->postNip($token, 100001)->assertStatus(201);

        Bus::assertDispatched(DispatchSandboxChargeWebhook::class, function ($job) {
            return $job->outcomeKind === 'failed' && $job->errorCode === 'insufficient_funds';
        });
    }

    public function test_default_amount_runs_to_success_and_updates_transaction(): void
    {
        // Sync queue + http fake so we can run end-to-end without a worker.
        config(['sandbox.webhook_delay_seconds' => 0]);
        Http::fake(['*' => Http::response('', 200)]);

        [$merchant, $token] = $this->setupSandboxMerchant();
        MerchantWebhook::create([
            'merchant_id' => $merchant->id,
            'url' => 'https://example.test/hook',
            'signing_secret' => 'whsec_test_secret',
        ]);

        $response = $this->postNip($token, 250000)->assertStatus(201);
        $reference = $response->json('reference');

        $tx = Transaction::where('reference', $reference)->first();
        $this->assertSame('success', $tx->status);
        $this->assertSame('sandbox', $tx->mode);

        Http::assertSent(function ($request) {
            $body = $request->body();
            $payload = json_decode($body, true);

            return $payload['event'] === 'charge.success'
                && isset($payload['data']['reference'])
                && $request->hasHeader('X-Readies-Signature');
        });
    }

    public function test_webhook_signature_is_verifiable(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        Http::fake(['*' => Http::response('', 200)]);

        [$merchant, $token] = $this->setupSandboxMerchant();
        $secret = 'whsec_test_'.bin2hex(random_bytes(8));
        MerchantWebhook::create([
            'merchant_id' => $merchant->id,
            'url' => 'https://example.test/hook',
            'signing_secret' => $secret,
        ]);

        $this->postNip($token, 250000)->assertStatus(201);

        Http::assertSent(function ($request) use ($secret) {
            $sig = $request->header('X-Readies-Signature')[0] ?? null;
            $this->assertNotNull($sig);

            return \App\Domain\Webhooks\WebhookDispatcher::verify($sig, $request->body(), $secret);
        });
    }

    public function test_rail_validation_rejects_unknown_rails(): void
    {
        [, $token] = $this->setupSandboxMerchant();

        $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 100,
            'currency' => 'NGN',
            'rail' => 'magic',
            'customer_email' => 'x@y.test',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_get_transaction_after_settle_returns_success(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        Http::fake();
        [, $token] = $this->setupSandboxMerchant();

        $reference = $this->postNip($token, 250000)->assertStatus(201)->json('reference');

        $this->withToken($token)
            ->getJson("/api/v1/transactions/{$reference}")
            ->assertStatus(200)
            ->assertJsonPath('data.reference', $reference)
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.mode', 'sandbox')
            ->assertJsonPath('data.rail', 'nip');
    }
}
