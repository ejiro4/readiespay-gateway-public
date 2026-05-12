<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use App\Jobs\DispatchSandboxChargeWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

final class InitializeChargeRailsTest extends TestCase
{
    use RefreshDatabase;
    use SandboxTestHelpers;

    public function test_ussd_returns_ussd_code_and_schedules_webhook(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $response = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 50000,
            'currency' => 'NGN',
            'rail' => 'ussd',
            'customer_email' => 'buyer@example.com',
        ])->assertStatus(201)
            ->assertJsonPath('rail', 'ussd');

        $this->assertMatchesRegularExpression('/^\*999\*[A-Za-z0-9]{6}#$/', $response->json('ussd_code'));
        Bus::assertDispatched(DispatchSandboxChargeWebhook::class);
    }

    public function test_qr_returns_payload_and_schedules_webhook(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $response = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 75000,
            'currency' => 'NGN',
            'rail' => 'qr',
            'customer_email' => 'buyer@example.com',
        ])->assertStatus(201)
            ->assertJsonPath('rail', 'qr');

        $this->assertStringStartsWith('READIES|SANDBOX|', $response->json('qr_payload'));
        Bus::assertDispatched(DispatchSandboxChargeWebhook::class);
    }

    public function test_card_returns_authorization_url_and_does_not_schedule_webhook_yet(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $response = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 150000,
            'currency' => 'NGN',
            'rail' => 'card',
            'customer_email' => 'buyer@example.com',
            'callback_url' => 'https://merchant.example.com/return',
        ])->assertStatus(201)
            ->assertJsonPath('rail', 'card');

        $this->assertStringContainsString('/api/v1/sandbox/checkout/', $response->json('authorization_url'));

        // Card flow waits for PAN submission — webhook not scheduled at /initialize.
        Bus::assertNotDispatched(DispatchSandboxChargeWebhook::class);
    }

    public function test_card_flow_with_magic_pan_settles_to_success(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        \Illuminate\Support\Facades\Http::fake();
        [, $token] = $this->setupSandboxMerchant();

        $reference = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 150000,
            'currency' => 'NGN',
            'rail' => 'card',
            'customer_email' => 'buyer@example.com',
        ])->json('reference');

        $this->postJson("/api/v1/sandbox/checkout/{$reference}", [
            'pan' => '4084 0840 8408 4081',
            'expiry' => '12/30',
            'cvv' => '123',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('otp_required', false);

        $tx = Transaction::where('reference', $reference)->first();
        $this->assertSame('success', $tx->status);
    }

    public function test_card_flow_with_declined_pan_settles_to_failed(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        \Illuminate\Support\Facades\Http::fake();
        [, $token] = $this->setupSandboxMerchant();

        $reference = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 150000,
            'currency' => 'NGN',
            'rail' => 'card',
            'customer_email' => 'buyer@example.com',
        ])->json('reference');

        $this->postJson("/api/v1/sandbox/checkout/{$reference}", [
            'pan' => '5060 6666 6666 6666 666',
            'expiry' => '12/30',
            'cvv' => '123',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'do_not_honour');

        $tx = Transaction::where('reference', $reference)->first();
        $this->assertSame('failed', $tx->status);
        $this->assertSame('do_not_honour', $tx->error_code);
    }

    public function test_card_flow_with_otp_pan_requires_otp(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        \Illuminate\Support\Facades\Http::fake();
        [, $token] = $this->setupSandboxMerchant();

        $reference = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 150000,
            'currency' => 'NGN',
            'rail' => 'card',
            'customer_email' => 'buyer@example.com',
        ])->json('reference');

        $this->postJson("/api/v1/sandbox/checkout/{$reference}", [
            'pan' => '4084 0000 0000 4081',
            'expiry' => '12/30',
            'cvv' => '123',
        ])->assertStatus(200)
            ->assertJsonPath('otp_required', true);

        // Wrong OTP fails.
        $this->postJson("/api/v1/sandbox/checkout/{$reference}/otp", ['otp' => '000000'])
            ->assertStatus(200)
            ->assertJsonPath('error_code', 'invalid_otp');

        $tx = Transaction::where('reference', $reference)->first();
        $this->assertSame('failed', $tx->status);
    }

    public function test_card_flow_with_correct_otp_succeeds(): void
    {
        config(['sandbox.webhook_delay_seconds' => 0]);
        \Illuminate\Support\Facades\Http::fake();
        [, $token] = $this->setupSandboxMerchant();

        $reference = $this->withToken($token)->postJson('/api/v1/transactions/initialize', [
            'amount_minor' => 150000,
            'currency' => 'NGN',
            'rail' => 'card',
            'customer_email' => 'buyer@example.com',
        ])->json('reference');

        $this->postJson("/api/v1/sandbox/checkout/{$reference}", [
            'pan' => '4084 0000 0000 4081',
            'expiry' => '12/30',
            'cvv' => '123',
        ])->assertStatus(200);

        $this->postJson("/api/v1/sandbox/checkout/{$reference}/otp", ['otp' => '123456'])
            ->assertStatus(200);

        $tx = Transaction::where('reference', $reference)->first();
        $this->assertSame('success', $tx->status);
    }
}
