<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Merchants\Services\LivePromotion;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Admin\RejectKycSubmissionRequest;
use App\Http\Requests\V1\Admin\RevokeKycApprovalRequest;
use App\Http\Resources\V1\AdminKycSubmissionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class AdminKycSubmissionsController extends Controller
{
    public function __construct(
        private readonly LivePromotion $livePromotion,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->requireReviewer($request);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'under_review', 'approved', 'rejected', 'needs_corrections'])],
            'submission_type' => ['sometimes', 'string', Rule::in(['sole_prop', 'ltd', 'mda', 'aggregator'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = KycSubmission::query()->with('merchant');

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        } else {
            // Default queue view: things that need action.
            $query->whereIn('status', ['pending', 'under_review']);
        }

        if (isset($validated['submission_type'])) {
            $query->where('submission_type', $validated['submission_type']);
        }

        $rows = $query
            ->orderByRaw("FIELD(status, 'pending', 'under_review', 'needs_corrections', 'rejected', 'approved')")
            ->orderBy('submitted_at')
            ->limit($validated['limit'] ?? 50)
            ->get();

        return new JsonResponse([
            'data' => AdminKycSubmissionResource::collection($rows)->toArray($request),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->requireReviewer($request);

        $submission = KycSubmission::with('merchant')->find($id);
        if ($submission === null) {
            throw new NotFound('Submission not found.');
        }

        return new JsonResponse([
            'data' => (new AdminKycSubmissionResource($submission))->toArray($request),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $admin = $this->requireApprover($request);

        $submission = KycSubmission::with('merchant')->find($id);
        if ($submission === null) {
            throw new NotFound('Submission not found.');
        }

        $result = $this->livePromotion->approve($submission, $admin->id);

        return new JsonResponse([
            'data' => (new AdminKycSubmissionResource($result['submission']->fresh(['merchant'])))->toArray($request),
            'keys_issued' => array_map(
                fn ($k) => ['prefix' => $k->prefix, 'last_four' => $k->lastFour, 'key_type' => $k->keyType],
                $result['keys'],
            ),
        ]);
    }

    public function reject(RejectKycSubmissionRequest $request, int $id): JsonResponse
    {
        $admin = $this->requireReviewer($request);

        $submission = KycSubmission::find($id);
        if ($submission === null) {
            throw new NotFound('Submission not found.');
        }

        $validated = $request->validated();
        $updated = $this->livePromotion->reject(
            $submission,
            $admin->id,
            $validated['reasons'],
            (bool) ($validated['needs_corrections'] ?? false),
        );

        return new JsonResponse([
            'data' => (new AdminKycSubmissionResource($updated->fresh(['merchant'])))->toArray($request),
        ]);
    }

    public function revokeApproval(RevokeKycApprovalRequest $request, int $id): JsonResponse
    {
        $admin = $this->requireApprover($request);

        $submission = KycSubmission::with('merchant')->find($id);
        if ($submission === null) {
            throw new NotFound('Submission not found.');
        }

        $validated = $request->validated();
        $updated = $this->livePromotion->revokeApproval($submission, $admin->id, $validated['reason']);

        return new JsonResponse([
            'data' => (new AdminKycSubmissionResource($updated->fresh(['merchant'])))->toArray($request),
        ]);
    }

    public function documentStream(Request $request, int $id, string $kind): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->requireReviewer($request);

        $submission = KycSubmission::find($id);
        if ($submission === null) {
            throw new NotFound('Submission not found.');
        }

        $doc = $submission->documents[$kind] ?? null;
        if ($doc === null || ! isset($doc['path'])) {
            throw new NotFound('Document not found on this submission.');
        }

        if (! Storage::disk('local')->exists($doc['path'])) {
            throw new NotFound('Document file missing from storage.');
        }

        return Storage::disk('local')->response($doc['path']);
    }

    private function requireReviewer(Request $request): AdminUser
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $admin->canReviewKyc()) {
            throw new Forbidden('Your role cannot review KYC.');
        }

        return $admin;
    }

    private function requireApprover(Request $request): AdminUser
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $admin->canApproveLivePromotion()) {
            throw new Forbidden('Your role cannot approve live promotions.');
        }

        return $admin;
    }
}
