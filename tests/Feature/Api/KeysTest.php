<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\Services\ApiKeyIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class KeysTest extends TestCase
{
    use RefreshDatabase;

    private function setupOwnerAndKeys(): array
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

        /** @var ApiKeyIssuer $issuer */
        $issuer = app(ApiKeyIssuer::class);
        $pk = $issuer->issue($merchant->id, 'sandbox', 'publishable');
        $sk = $issuer->issue($merchant->id, 'sandbox', 'secret');

        return [$merchant, $owner, $token, $pk, $sk];
    }

    public function test_list_test_keys_returns_publishable_plaintext_masks_secret(): void
    {
        [, , $token, $pk, $sk] = $this->setupOwnerAndKeys();

        $response = $this->withToken($token)->getJson('/api/v1/merchant/keys/test');

        $response->assertStatus(200)
            ->assertJsonPath('environment', 'test')
            ->assertJsonCount(2, 'data');

        $data = $response->json('data');
        $publishable = collect($data)->firstWhere('type', 'publishable');
        $secret = collect($data)->firstWhere('type', 'secret');

        $this->assertSame($pk->plaintext, $publishable['key']);
        $this->assertNull($secret['key']);
        $this->assertSame($sk->lastFour, $secret['last_four']);
    }

    public function test_list_test_keys_only_returns_current_merchant(): void
    {
        [, , $token] = $this->setupOwnerAndKeys();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $otherIssuer = app(ApiKeyIssuer::class);
        $otherIssuer->issue($other->id, 'sandbox', 'publishable');

        $this->withToken($token)->getJson('/api/v1/merchant/keys/test')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data'); // own 2, not the foreign one
    }

    public function test_list_live_keys_empty_for_sandbox_merchant(): void
    {
        [$merchant, , $token] = $this->setupOwnerAndKeys();

        $this->withToken($token)->getJson('/api/v1/merchant/keys/live')
            ->assertStatus(200)
            ->assertJsonPath('environment', 'live')
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('activation.merchant_status', 'sandbox')
            ->assertJsonPath('activation.requested_at', null);
    }

    public function test_rotate_revokes_old_and_returns_new_plaintext(): void
    {
        [, , $token, , $sk] = $this->setupOwnerAndKeys();
        $secretRow = ApiKey::where('key_type', 'secret')->whereNull('revoked_at')->firstOrFail();

        $response = $this->withToken($token)->postJson("/api/v1/merchant/keys/{$secretRow->id}/rotate");

        $response->assertStatus(201)
            ->assertJsonPath('data.type', 'secret');

        $newPlaintext = $response->json('data.key');
        $this->assertIsString($newPlaintext);
        $this->assertStringStartsWith('sk_test_', $newPlaintext);
        $this->assertNotSame($sk->plaintext, $newPlaintext);

        // old row is revoked
        $secretRow->refresh();
        $this->assertNotNull($secretRow->revoked_at);

        // new row exists + active + matches returned plaintext
        $newRow = ApiKey::where('key_type', 'secret')->whereNull('revoked_at')->firstOrFail();
        $this->assertSame(hash('sha256', $newPlaintext), $newRow->key_hash);
    }

    public function test_non_owner_cannot_rotate(): void
    {
        [$merchant, , ] = $this->setupOwnerAndKeys();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;
        $secretRow = ApiKey::where('key_type', 'secret')->firstOrFail();

        $this->withToken($devToken)->postJson("/api/v1/merchant/keys/{$secretRow->id}/rotate")
            ->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_rotate_foreign_merchant_key_404(): void
    {
        [, , $token] = $this->setupOwnerAndKeys();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $foreign = app(ApiKeyIssuer::class)->issue($other->id, 'sandbox', 'secret');

        $this->withToken($token)->postJson("/api/v1/merchant/keys/{$foreign->id}/rotate")
            ->assertStatus(404)->assertJsonPath('code', 'NOT_FOUND');
    }

    private function makeKycReady(Merchant $merchant): void
    {
        $merchant->forceFill(['type' => 'sole_prop', 'business_name' => 'Acme'])->save();
        KycSubmission::create([
            'merchant_id' => $merchant->id,
            'tier' => 'tier2',
            'submission_type' => 'sole_prop',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
    }

    public function test_request_live_flips_merchant_to_under_review(): void
    {
        [$merchant, , $token] = $this->setupOwnerAndKeys();
        $this->makeKycReady($merchant);

        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(202)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('merchant.status', 'under_review');

        $merchant->refresh();
        $this->assertSame('under_review', $merchant->status);
        $this->assertNotNull($merchant->live_activation_requested_at);
    }

    public function test_cannot_request_live_twice(): void
    {
        [$merchant, , $token] = $this->setupOwnerAndKeys();
        $this->makeKycReady($merchant);

        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')->assertStatus(202);
        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_request_live_blocks_developer_type(): void
    {
        [, , $token] = $this->setupOwnerAndKeys(); // setup leaves merchant as developer

        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('details.0.field', 'type');
    }

    public function test_request_live_blocks_without_kyc_submission(): void
    {
        [$merchant, , $token] = $this->setupOwnerAndKeys();
        $merchant->forceFill(['type' => 'sole_prop', 'business_name' => 'Acme'])->save();

        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('details.0.field', 'kyc');
    }

    public function test_request_live_blocks_when_only_rejected_submissions(): void
    {
        [$merchant, , $token] = $this->setupOwnerAndKeys();
        $merchant->forceFill(['type' => 'sole_prop', 'business_name' => 'Acme'])->save();
        KycSubmission::create([
            'merchant_id' => $merchant->id,
            'tier' => 'tier2',
            'submission_type' => 'sole_prop',
            'status' => 'rejected',
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
        ]);

        $this->withToken($token)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(422)
            ->assertJsonPath('details.0.field', 'kyc');
    }

    public function test_non_owner_cannot_request_live(): void
    {
        [$merchant, , ] = $this->setupOwnerAndKeys();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;

        $this->withToken($devToken)->postJson('/api/v1/merchant/keys/live/request')
            ->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }
}
