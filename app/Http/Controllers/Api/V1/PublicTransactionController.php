<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ledger\Models\Transaction;
use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TransactionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicTransactionController extends Controller
{
    public function show(Request $request, string $reference): JsonResponse
    {
        $merchantId = (int) $request->attributes->get('merchant_id');

        $transaction = Transaction::query()
            ->where('merchant_id', $merchantId)
            ->where('reference', $reference)
            ->first();

        if ($transaction === null) {
            throw new NotFound('Transaction not found.');
        }

        return new JsonResponse([
            'data' => (new TransactionResource($transaction))->toArray($request),
        ]);
    }
}
