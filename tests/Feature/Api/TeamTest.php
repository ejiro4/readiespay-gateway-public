<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Notifications\MerchantUserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class TeamTest extends TestCase
{
    use RefreshDatabase;

    private function makeMerchantWithOwner(): array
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

    public function test_index_lists_only_own_merchant_users(): void
    {
        [$merchant, , $token] = $this->makeMerchantWithOwner();

        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);

        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        MerchantUser::create([
            'merchant_id' => $other->id,
            'email' => 'stranger@other.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);

        $response = $this->withToken($token)->getJson('/api/v1/merchant/users');

        $response->assertStatus(200)->assertJsonCount(2, 'data');
        $emails = array_column($response->json('data'), 'email');
        $this->assertContains('owner@acme.ng', $emails);
        $this->assertContains('dev@acme.ng', $emails);
        $this->assertNotContains('stranger@other.ng', $emails);
    }

    public function test_invite_sends_notification_and_creates_user(): void
    {
        Notification::fake();
        [, , $token] = $this->makeMerchantWithOwner();

        $response = $this->withToken($token)->postJson('/api/v1/merchant/users', [
            'name' => 'Devon Dev',
            'email' => 'devon@acme.ng',
            'role' => 'developer',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.email', 'devon@acme.ng')
            ->assertJsonPath('data.role', 'developer')
            ->assertJsonPath('data.name', 'Devon Dev');

        $invited = MerchantUser::where('email', 'devon@acme.ng')->firstOrFail();
        Notification::assertSentTo($invited, MerchantUserInvitation::class);
    }

    public function test_invite_duplicate_email_422(): void
    {
        [, , $token] = $this->makeMerchantWithOwner();

        $response = $this->withToken($token)->postJson('/api/v1/merchant/users', [
            'name' => 'Jane',
            'email' => 'owner@acme.ng', // already taken
            'role' => 'developer',
        ]);

        $response->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_non_owner_cannot_invite(): void
    {
        [$merchant, , ] = $this->makeMerchantWithOwner();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $devToken = $dev->createToken('dashboard')->plainTextToken;

        $this->withToken($devToken)->postJson('/api/v1/merchant/users', [
            'name' => 'X',
            'email' => 'x@acme.ng',
            'role' => 'developer',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_destroy_disables_user_and_revokes_tokens(): void
    {
        [$merchant, , $token] = $this->makeMerchantWithOwner();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);
        $dev->createToken('mobile');
        $this->assertSame(2, \Laravel\Sanctum\PersonalAccessToken::count()); // owner + dev

        $this->withToken($token)->deleteJson("/api/v1/merchant/users/{$dev->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $dev->id);

        $dev->refresh();
        $this->assertNotNull($dev->disabled_at);
        $this->assertSame(1, \Laravel\Sanctum\PersonalAccessToken::count()); // dev's token gone
    }

    public function test_cannot_destroy_self(): void
    {
        [, $owner, $token] = $this->makeMerchantWithOwner();

        $this->withToken($token)->deleteJson("/api/v1/merchant/users/{$owner->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $owner->refresh();
        $this->assertNull($owner->disabled_at);
    }

    public function test_owner_can_disable_another_owner_when_more_remain(): void
    {
        [$merchant, , $token] = $this->makeMerchantWithOwner();
        $owner2 = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'owner2@acme.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);

        $this->withToken($token)->deleteJson("/api/v1/merchant/users/{$owner2->id}")
            ->assertStatus(200);

        $owner2->refresh();
        $this->assertNotNull($owner2->disabled_at);
    }

    public function test_disabled_user_cannot_log_in(): void
    {
        [$merchant, , ] = $this->makeMerchantWithOwner();
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'disabled@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'role' => 'developer',
            'disabled_at' => now(),
            'accepted_tos_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'disabled@acme.ng',
            'password' => 'correct horse battery staple',
        ])->assertStatus(401)->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_destroy_foreign_merchant_user_404(): void
    {
        [, , $token] = $this->makeMerchantWithOwner();
        $other = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $foreign = MerchantUser::create([
            'merchant_id' => $other->id,
            'email' => 'someone@other.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);

        $this->withToken($token)->deleteJson("/api/v1/merchant/users/{$foreign->id}")
            ->assertStatus(404)->assertJsonPath('code', 'NOT_FOUND');
    }

}
