<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Admin;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Models\ApiKey;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminKycQueueTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(string $role = 'compliance'): array
    {
        $admin = AdminUser::create([
            'email' => $role.'@readiespay.com',
            'name' => ucfirst($role),
            'role' => $role,
            'password' => Hash::make('verysecurepassword12345'),
        ]);

        return [$admin, $admin->createToken('test')->plainTextToken];
    }

    private function makePendingSubmission(): array
    {
        $merchant = Merchant::create([
            'type' => 'sole_prop',
            'status' => 'under_review',
            'business_name' => 'Test Trader',
        ]);
        MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'm@test.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);
        $submission = KycSubmission::create([
            'merchant_id' => $merchant->id,
            'tier' => 'tier2',
            'submission_type' => 'sole_prop',
            'status' => 'pending',
            'bvn' => '22345678901',
            'bvn_verified_at' => now(),
            'documents' => [
                'government_id' => ['document_id' => 'x', 'path' => 'kyc/'.$merchant->id.'/g.pdf'],
                'utility_bill' => ['document_id' => 'y', 'path' => 'kyc/'.$merchant->id.'/u.pdf'],
                'selfie' => ['document_id' => 'z', 'path' => 'kyc/'.$merchant->id.'/s.jpg'],
            ],
            'submitted_at' => now(),
        ]);

        return [$merchant, $submission];
    }

    public function test_admin_login_issues_token(): void
    {
        AdminUser::create([
            'email' => 'comp@readiespay.com',
            'role' => 'compliance',
            'password' => Hash::make('verysecurepassword12345'),
        ]);

        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'comp@readiespay.com',
            'password' => 'verysecurepassword12345',
        ])
            ->assertStatus(200)
            ->assertJsonStructure(['token', 'admin' => ['id', 'email', 'role']]);
    }

    public function test_admin_login_rejects_wrong_password(): void
    {
        AdminUser::create([
            'email' => 'comp@readiespay.com',
            'role' => 'compliance',
            'password' => Hash::make('verysecurepassword12345'),
        ]);

        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'comp@readiespay.com',
            'password' => 'wrong',
        ])->assertStatus(401)->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_merchant_user_cannot_access_admin_routes(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox', 'business_name' => 'x']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'm@x.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);
        $token = $user->createToken('dashboard')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/kyc-submissions')
            ->assertStatus(401);
    }

    public function test_queue_defaults_to_open_submissions(): void
    {
        [, $token] = $this->makeAdmin();
        $this->makePendingSubmission();

        $this->withToken($token)
            ->getJson('/api/v1/admin/kyc-submissions')
            ->assertStatus(200)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonCount(1, 'data');
    }

    public function test_queue_filters_by_status(): void
    {
        [, $token] = $this->makeAdmin();
        [, $pending] = $this->makePendingSubmission();
        $pending->forceFill(['status' => 'approved', 'reviewed_at' => now()])->save();

        $this->withToken($token)
            ->getJson('/api/v1/admin/kyc-submissions?status=approved')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->getJson('/api/v1/admin/kyc-submissions')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_approve_flips_merchant_live_and_issues_live_keys(): void
    {
        [$admin, $token] = $this->makeAdmin();
        [$merchant, $submission] = $this->makePendingSubmission();

        $response = $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewer_id', $admin->id);

        $merchant->refresh();
        $this->assertSame('live', $merchant->status);
        $this->assertSame('tier2', $merchant->kyc_tier_current);

        $this->assertSame(
            2,
            ApiKey::where('merchant_id', $merchant->id)->where('environment', 'live')->count(),
            'approve should issue one publishable + one secret live key',
        );

        $issued = $response->json('keys_issued');
        $this->assertCount(2, $issued);
    }

    public function test_approve_is_idempotent_on_keys(): void
    {
        [, $token] = $this->makeAdmin();
        [$merchant, $submission] = $this->makePendingSubmission();

        $this->withToken($token)->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve");

        // Re-approving an already-approved submission must fail so we don't ever double-issue keys.
        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve")
            ->assertStatus(422);

        $this->assertSame(2, ApiKey::where('merchant_id', $merchant->id)->where('environment', 'live')->count());
    }

    public function test_reject_sends_merchant_back_to_sandbox_with_reasons(): void
    {
        [, $token] = $this->makeAdmin();
        [$merchant, $submission] = $this->makePendingSubmission();

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/reject", [
                'reasons' => [
                    ['field' => 'utility_bill', 'message' => 'Bill is older than 90 days.'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected');

        $merchant->refresh();
        $this->assertSame('sandbox', $merchant->status);
        $this->assertSame(0, ApiKey::where('merchant_id', $merchant->id)->where('environment', 'live')->count());
    }

    public function test_reject_with_needs_corrections_flag(): void
    {
        [, $token] = $this->makeAdmin();
        [, $submission] = $this->makePendingSubmission();

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/reject", [
                'reasons' => [['message' => 'Selfie blurry.']],
                'needs_corrections' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'needs_corrections');
    }

    public function test_reject_requires_at_least_one_reason(): void
    {
        [, $token] = $this->makeAdmin();
        [, $submission] = $this->makePendingSubmission();

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/reject", ['reasons' => []])
            ->assertStatus(422);
    }

    public function test_support_role_cannot_approve(): void
    {
        [, $token] = $this->makeAdmin('support');
        [, $submission] = $this->makePendingSubmission();

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve")
            ->assertStatus(403);
    }

    public function test_disabled_admin_blocked(): void
    {
        [$admin, $token] = $this->makeAdmin();
        $admin->forceFill(['disabled_at' => now()])->save();

        $this->withToken($token)
            ->getJson('/api/v1/admin/kyc-submissions')
            ->assertStatus(403);
    }

    public function test_revoke_approval_moves_merchant_back_and_revokes_live_keys(): void
    {
        [$admin, $token] = $this->makeAdmin();
        [$merchant, $submission] = $this->makePendingSubmission();

        $this->withToken($token)->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve")->assertStatus(200);

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/revoke-approval", [
                'reason' => 'Compliance flag raised post-approval.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reviewer_id', $admin->id)
            ->assertJsonPath('data.rejection_reasons.0.field', 'approval_revoked');

        $merchant->refresh();
        $this->assertSame('sandbox', $merchant->status);

        $liveKeysActive = ApiKey::where('merchant_id', $merchant->id)
            ->where('environment', 'live')
            ->whereNull('revoked_at')
            ->count();
        $this->assertSame(0, $liveKeysActive, 'all live keys must be revoked');

        $liveKeysTotal = ApiKey::where('merchant_id', $merchant->id)->where('environment', 'live')->count();
        $this->assertSame(2, $liveKeysTotal, 'rows are kept (audit) but stamped revoked_at');
    }

    public function test_revoke_approval_only_works_on_approved_submissions(): void
    {
        [, $token] = $this->makeAdmin();
        [, $submission] = $this->makePendingSubmission();

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/revoke-approval", [
                'reason' => 'Trying on a pending one.',
            ])
            ->assertStatus(422);
    }

    public function test_revoke_approval_requires_reason(): void
    {
        [, $token] = $this->makeAdmin();
        [, $submission] = $this->makePendingSubmission();

        $this->withToken($token)->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/approve")->assertStatus(200);

        $this->withToken($token)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/revoke-approval", ['reason' => ''])
            ->assertStatus(422);
    }

    public function test_support_role_cannot_revoke_approval(): void
    {
        [, $supportToken] = $this->makeAdmin('support');
        [, $submission] = $this->makePendingSubmission();
        // Put the submission into approved state directly so this test makes
        // exactly one authenticated request (Laravel's auth guard caches the
        // resolved user across calls within a single test, so token-switching
        // mid-test would not actually re-authenticate).
        $submission->forceFill(['status' => 'approved', 'reviewed_at' => now()])->save();

        $this->withToken($supportToken)
            ->postJson("/api/v1/admin/kyc-submissions/{$submission->id}/revoke-approval", [
                'reason' => 'Trying without approver role.',
            ])
            ->assertStatus(403);
    }

    public function test_unauthenticated_browser_request_returns_401_not_500(): void
    {
        // Regression: a browser-tab request (Accept: text/html) used to crash on
        // route('login') with a 500 because the API app has no login route.
        // After registering redirectGuestsTo(null) it should return 401 JSON.
        $this->get('/api/v1/admin/kyc-submissions/1/documents/selfie', ['Accept' => 'text/html'])
            ->assertStatus(401);
    }
}
