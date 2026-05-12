<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class KycSubmissionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $merchantOverrides
     * @return array{Merchant, MerchantUser, string}
     */
    private function setupSoleProp(array $merchantOverrides = []): array
    {
        $merchant = Merchant::create(array_merge([
            'type' => 'sole_prop',
            'status' => 'sandbox',
            'business_name' => 'Okoro Traders',
        ], $merchantOverrides));

        $owner = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'john@okoro.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);

        return [$merchant, $owner, $owner->createToken('dashboard')->plainTextToken];
    }

    private function validPayload(): array
    {
        return [
            'bvn' => '22345678901',
            'documents' => [
                'government_id' => [
                    'document_id' => '11111111-1111-1111-1111-111111111111',
                    'path' => 'kyc/1/gov.pdf',
                ],
                'utility_bill' => [
                    'document_id' => '22222222-2222-2222-2222-222222222222',
                    'path' => 'kyc/1/bill.pdf',
                ],
                'selfie' => [
                    'document_id' => '33333333-3333-3333-3333-333333333333',
                    'path' => 'kyc/1/selfie.jpg',
                ],
            ],
        ];
    }

    public function test_submission_creates_row_verifies_bvn_and_flips_status(): void
    {
        [$merchant, , $token] = $this->setupSoleProp();

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(201)
            ->assertJsonPath('data.submission_type', 'sole_prop')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.bvn_last4', '8901');

        $this->assertDatabaseHas('kyc_submissions', [
            'merchant_id' => $merchant->id,
            'submission_type' => 'sole_prop',
            'status' => 'pending',
        ]);

        $submission = KycSubmission::where('merchant_id', $merchant->id)->first();
        $this->assertNotNull($submission->bvn_verified_at, 'stub BVN verifier should match for BVN ending in non-0/9');
        $this->assertNull($submission->risk_flags);

        $merchant->refresh();
        $this->assertSame('under_review', $merchant->status);
        $this->assertSame('tier2', $merchant->kyc_tier_target);
        $this->assertNotNull($merchant->live_activation_requested_at);
    }

    public function test_submission_records_risk_flag_on_bvn_mismatch(): void
    {
        [$merchant, , $token] = $this->setupSoleProp();

        $payload = $this->validPayload();
        $payload['bvn'] = '22345678900'; // stub: trailing 0 → mismatched

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $payload)
            ->assertStatus(201);

        $submission = KycSubmission::where('merchant_id', $merchant->id)->first();
        $this->assertNull($submission->bvn_verified_at);
        $this->assertNotNull($submission->risk_flags);
        $this->assertSame('bvn_mismatch', $submission->risk_flags[0]['code']);
    }

    public function test_submission_rejects_invalid_bvn(): void
    {
        [, , $token] = $this->setupSoleProp();

        $payload = $this->validPayload();
        $payload['bvn'] = '123'; // too short

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_submission_requires_all_three_documents(): void
    {
        [, , $token] = $this->setupSoleProp();

        $payload = $this->validPayload();
        unset($payload['documents']['selfie']);

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $payload)
            ->assertStatus(422);
    }

    public function test_submission_blocks_when_type_not_sole_prop(): void
    {
        [, , $token] = $this->setupSoleProp(['type' => 'developer']);

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(422);
    }

    public function test_submission_blocks_when_already_under_review(): void
    {
        [, , $token] = $this->setupSoleProp();

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(201);

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(422);
    }

    public function test_non_owner_cannot_submit(): void
    {
        [$merchant, , ] = $this->setupSoleProp();
        $dev = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'dev@okoro.ng',
            'password' => Hash::make('xxxxxxxxxxxx'),
            'role' => 'developer',
            'accepted_tos_at' => now(),
        ]);

        $this->withToken($dev->createToken('dashboard')->plainTextToken)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(403);
    }

    public function test_index_lists_only_this_merchants_submissions(): void
    {
        [$merchant, , $token] = $this->setupSoleProp();
        $other = Merchant::create(['type' => 'sole_prop', 'status' => 'sandbox', 'business_name' => 'Other']);
        KycSubmission::create([
            'merchant_id' => $other->id,
            'tier' => 'tier2',
            'submission_type' => 'sole_prop',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions', $this->validPayload())
            ->assertStatus(201);

        $response = $this->withToken($token)
            ->getJson('/api/v1/merchant/kyc/submissions')
            ->assertStatus(200);

        $rows = $response->json('data');
        $this->assertCount(1, $rows);
    }

    /**
     * @return array{Merchant, MerchantUser, string}
     */
    private function setupLtdOrAggregator(string $type): array
    {
        $merchant = Merchant::create([
            'type' => $type,
            'status' => 'sandbox',
            'business_name' => 'Acme Platforms Limited',
        ]);

        $owner = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => $type.'@acme.ng',
            'password' => Hash::make('hunter2hunter2'),
            'role' => 'owner',
            'accepted_tos_at' => now(),
        ]);

        return [$merchant, $owner, $owner->createToken('dashboard')->plainTextToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function validLtdPayload(bool $withPlatformAgreement = false): array
    {
        $payload = [
            'cac_class' => 'LTD',
            'cac_number' => '1234567',
            'tin' => '12345678',
            'directors' => [
                ['name' => 'Adebayo Okoro', 'bvn' => '22345678901'],
                ['name' => 'Chioma Eze', 'bvn' => '12345678901'],
            ],
            'documents' => [
                'cac_certificate' => [
                    'document_id' => '11111111-1111-1111-1111-111111111111',
                    'path' => 'kyc/1/cac.pdf',
                ],
                'memart' => [
                    'document_id' => '22222222-2222-2222-2222-222222222222',
                    'path' => 'kyc/1/memart.pdf',
                ],
                'bank_statement' => [
                    'document_id' => '33333333-3333-3333-3333-333333333333',
                    'path' => 'kyc/1/bank.pdf',
                ],
                'utility_bill' => [
                    'document_id' => '44444444-4444-4444-4444-444444444444',
                    'path' => 'kyc/1/utility.pdf',
                ],
            ],
        ];

        if ($withPlatformAgreement) {
            $payload['documents']['platform_agreement'] = [
                'document_id' => '55555555-5555-5555-5555-555555555555',
                'path' => 'kyc/1/platform.pdf',
            ];
        }

        return $payload;
    }

    public function test_aggregator_submits_with_platform_agreement(): void
    {
        [$merchant, , $token] = $this->setupLtdOrAggregator('aggregator');

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions/ltd', $this->validLtdPayload(true))
            ->assertStatus(201)
            ->assertJsonPath('data.submission_type', 'aggregator')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('kyc_submissions', [
            'merchant_id' => $merchant->id,
            'submission_type' => 'aggregator',
            'cac_class' => 'LTD',
        ]);

        $merchant->refresh();
        $this->assertSame('under_review', $merchant->status);
    }

    public function test_aggregator_blocked_without_platform_agreement(): void
    {
        [, , $token] = $this->setupLtdOrAggregator('aggregator');

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions/ltd', $this->validLtdPayload(false))
            ->assertStatus(422)
            ->assertJsonPath('details.0.field', 'documents.platform_agreement');
    }

    public function test_ltd_does_not_require_platform_agreement(): void
    {
        [$merchant, , $token] = $this->setupLtdOrAggregator('ltd');

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions/ltd', $this->validLtdPayload(false))
            ->assertStatus(201)
            ->assertJsonPath('data.submission_type', 'ltd');

        $this->assertDatabaseHas('kyc_submissions', [
            'merchant_id' => $merchant->id,
            'submission_type' => 'ltd',
        ]);
    }

    public function test_bn_skips_memart_requirement(): void
    {
        [, , $token] = $this->setupLtdOrAggregator('ltd');

        $payload = $this->validLtdPayload(false);
        $payload['cac_class'] = 'BN';
        unset($payload['documents']['memart']);

        $this->withToken($token)
            ->postJson('/api/v1/merchant/kyc/submissions/ltd', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.submission_type', 'ltd');
    }

    public function test_document_upload_stores_file_and_returns_id(): void
    {
        Storage::fake('local');
        [, , $token] = $this->setupSoleProp();

        $file = UploadedFile::fake()->image('passport.jpg', 400, 400);

        $response = $this->withToken($token)
            ->post('/api/v1/merchant/kyc/documents', [
                'kind' => 'government_id',
                'file' => $file,
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('data.kind', 'government_id')
            ->assertJsonStructure(['data' => ['document_id', 'path', 'sha256', 'size', 'mime']]);

        $path = $response->json('data.path');
        Storage::disk('local')->assertExists($path);
    }

    public function test_document_upload_rejects_unknown_kind(): void
    {
        Storage::fake('local');
        [, , $token] = $this->setupSoleProp();

        $this->withToken($token)
            ->post('/api/v1/merchant/kyc/documents', [
                'kind' => 'passport_photo', // not in the allowlist
                'file' => UploadedFile::fake()->image('x.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }
}
