<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreKycDocumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class KycDocumentsController extends Controller
{
    public function store(StoreKycDocumentRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $validated = $request->validated();
        $file = $request->file('file');
        $kind = $validated['kind'];

        $uuid = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $storedName = "{$uuid}_{$kind}.{$extension}";
        $relativeDir = "kyc/{$user->merchant_id}";
        $relativePath = "{$relativeDir}/{$storedName}";

        // sha256 for audit + dedupe; hash_file before Storage::put because after move the tmp path is gone.
        $sha256 = hash_file('sha256', $file->getRealPath());

        Storage::disk('local')->putFileAs($relativeDir, $file, $storedName);

        return new JsonResponse([
            'data' => [
                'document_id' => $uuid,
                'kind' => $kind,
                'filename' => $file->getClientOriginalName(),
                'path' => $relativePath,
                'size' => $file->getSize(),
                'mime' => $file->getClientMimeType(),
                'sha256' => $sha256,
                'uploaded_at' => now()->toIso8601String(),
            ],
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
            throw new Forbidden('Only owners can upload KYC documents.');
        }
    }
}
