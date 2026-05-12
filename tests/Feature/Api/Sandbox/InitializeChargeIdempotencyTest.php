<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

final class InitializeChargeIdempotencyTest extends TestCase
{
    use RefreshDatabase;
    use SandboxTestHelpers;

    private const BODY = [
        'amount_minor' => 250000,
        'currency' => 'NGN',
        'rail' => 'nip',
        'customer_email' => 'buyer@example.com',
    ];

    public function test_replay_with_same_key_and_payload_returns_cached_response(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();
        $key = 'idem-'.bin2hex(random_bytes(8));

        $first = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/transactions/initialize', self::BODY)
            ->assertStatus(201);

        $second = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/transactions/initialize', self::BODY)
            ->assertStatus(201);

        $this->assertSame($first->json('reference'), $second->json('reference'));
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_replay_with_same_key_but_different_payload_returns_409(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();
        $key = 'idem-'.bin2hex(random_bytes(8));

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/transactions/initialize', self::BODY)
            ->assertStatus(201);

        $different = self::BODY;
        $different['amount_minor'] = 999999;

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/transactions/initialize', $different)
            ->assertStatus(409)
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_MISUSE');
    }

    public function test_no_idempotency_key_creates_distinct_transactions(): void
    {
        Bus::fake();
        [, $token] = $this->setupSandboxMerchant();

        $a = $this->withToken($token)->postJson('/api/v1/transactions/initialize', self::BODY)->assertStatus(201);
        $b = $this->withToken($token)->postJson('/api/v1/transactions/initialize', self::BODY)->assertStatus(201);

        $this->assertNotSame($a->json('reference'), $b->json('reference'));
        $this->assertSame(2, Transaction::query()->count());
    }
}
