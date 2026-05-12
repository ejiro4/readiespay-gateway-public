<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Kyc\Models\KycSubmission;
use App\Domain\Kyc\Services\KycSubmissionService;
use App\Domain\Merchants\Models\MerchantUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreKycSubmissionRequest;
use App\Http\Requests\V1\StoreLtdKycSubmissionRequest;
use App\Http\Resources\V1\KycSubmissionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class KycSubmissionsController extends Controller
{
    public function __construct(
        private readonly KycSubmissionService $submissions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $rows = KycSubmission::query()
            ->where('merchant_id', $user->merchant_id)
            ->orderByDesc('submitted_at')
            ->get();

        return new JsonResponse([
            'data' => KycSubmissionResource::collection($rows)->toArray($request),
        ]);
    }

    public function store(StoreKycSubmissionRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $merchant = $user->merchant;
        if ($merchant === null) {
            throw new ValidationFailed(
                'Merchant record is missing.',
                [['field' => 'merchant', 'message' => 'Contact support.']],
            );
        }

        $submission = $this->submissions->submitSoleProp($merchant, $request->validated());

        return new JsonResponse([
            'data' => (new KycSubmissionResource($submission))->toArray($request),
        ], 201);
    }

    public function storeLtd(StoreLtdKycSubmissionRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $merchant = $user->merchant;
        if ($merchant === null) {
            throw new ValidationFailed(
                'Merchant record is missing.',
                [['field' => 'merchant', 'message' => 'Contact support.']],
            );
        }

        $submission = $this->submissions->submitLtd($merchant, $request->validated());

        return new JsonResponse([
            'data' => (new KycSubmissionResource($submission))->toArray($request),
        ], 201);
    }

    private function requireUser(Request $request): MerchantUser
    {
        $user = $request->user();
        if (! $user instanceof MerchantUser || $user->merchant_id === null) {
            throw new NotFound('Merchant context missing.');
        }

        return $user;
    }

    private function requireOwner(MerchantUser $user): void
    {
        if (! $user->isOwner()) {
            throw new Forbidden('Only owners can submit KYC.');
        }
    }
}
