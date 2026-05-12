<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\Models\MerchantWebhook;
use App\Domain\Webhooks\WebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class WebhooksTest extends TestCase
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

    public function test_index_returns_empty_when_no_webhook(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->getJson('/api/v1/merchant/webhooks')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_store_creates_with_secret_on_first_call(): void
    {
        [, , $token] = $this->setupOwner();

        $response = $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/hooks/readies',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.url', 'https://example.com/hooks/readies');

        $secret = $response->json('data.signing_secret');
        $this->assertIsString($secret);
        $this->assertStringStartsWith('whsec_', $secret);

        $this->assertSame(1, MerchantWebhook::count());
    }

    public function test_store_updates_url_on_second_call_keeps_secret(): void
    {
        [, , $token] = $this->setupOwner();

        $first = $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/v1',
        ])->assertStatus(201);

        $original = $first->json('data.signing_secret');

        $second = $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/v2',
        ])->assertStatus(200)
          ->assertJsonPath('data.url', 'https://example.com/v2');

        $this->assertSame($original, $second->json('data.signing_secret'));
        $this->assertSame(1, MerchantWebhook::count());
    }

    public function test_store_rejects_http_url(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'http://insecure.example.com/hook',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_non_owner_cannot_store(): void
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

        $this->withToken($devToken)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/hook',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_rotate_secret_changes_secret(): void
    {
        [, , $token] = $this->setupOwner();

        $create = $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/hook',
        ]);
        $id = $create->json('data.id');
        $old = $create->json('data.signing_secret');

        $rotated = $this->withToken($token)->postJson("/api/v1/merchant/webhooks/{$id}/rotate-secret");
        $rotated->assertStatus(200);

        $this->assertNotSame($old, $rotated->json('data.signing_secret'));
    }

    public function test_destroy_removes_webhook(): void
    {
        [, , $token] = $this->setupOwner();
        $create = $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://example.com/hook',
        ]);
        $id = $create->json('data.id');

        $this->withToken($token)->deleteJson("/api/v1/merchant/webhooks/{$id}")
            ->assertStatus(200);

        $this->assertSame(0, MerchantWebhook::count());
    }

    public function test_test_fires_signed_request_and_records_response(): void
    {
        Http::fake([
            'hooks.example.com/*' => Http::response('ok', 200),
        ]);

        [, , $token] = $this->setupOwner();
        $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://hooks.example.com/readies',
        ]);

        $response = $this->withToken($token)->postJson('/api/v1/merchant/webhooks/test');

        $response->assertStatus(200)
            ->assertJsonPath('delivery.status', 200)
            ->assertJsonPath('delivery.succeeded', true);

        Http::assertSent(function ($request) {
            return $request->hasHeader('X-Readies-Signature')
                && $request->hasHeader('X-Readies-Event-Id')
                && str_contains($request->header('X-Readies-Signature')[0], 'v1=');
        });

        $webhook = MerchantWebhook::first();
        $this->assertNotNull($webhook->last_delivered_at);
        $this->assertSame(200, $webhook->last_response_status);
    }

    public function test_test_without_configured_url_returns_422(): void
    {
        [, , $token] = $this->setupOwner();

        $this->withToken($token)->postJson('/api/v1/merchant/webhooks/test')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_signature_verify_helper_round_trips(): void
    {
        Http::fake([
            'hooks.example.com/*' => Http::response('ok', 200),
        ]);

        [, , $token] = $this->setupOwner();
        $this->withToken($token)->postJson('/api/v1/merchant/webhooks', [
            'url' => 'https://hooks.example.com/readies',
        ]);
        $secret = MerchantWebhook::firstOrFail()->signing_secret;

        $this->withToken($token)->postJson('/api/v1/merchant/webhooks/test')->assertStatus(200);

        Http::assertSent(function ($request) use ($secret) {
            $sig = $request->header('X-Readies-Signature')[0] ?? '';
            $body = $request->body();

            return WebhookDispatcher::verify($sig, $body, $secret);
        });
    }
}
