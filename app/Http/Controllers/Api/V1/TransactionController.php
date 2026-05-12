<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ledger\Models\Transaction;
use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListTransactionsRequest;
use App\Http\Resources\V1\TransactionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransactionController extends Controller
{
    public function index(ListTransactionsRequest $request): JsonResponse
    {
        $merchantId = $this->requireMerchantId($request);
        $validated = $request->validated();

        $query = Transaction::query()
            ->where('merchant_id', $merchantId)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $rail = $validated['rail'] ?? $validated['channel'] ?? null;
        if ($rail !== null) {
            $query->where('rail', $rail);
        }

        if (isset($validated['reference'])) {
            $query->where('reference', 'like', $validated['reference'].'%');
        }

        if (isset($validated['customer_email'])) {
            $query->where('customer_email', strtolower($validated['customer_email']));
        }

        if (isset($validated['date_from'])) {
            $query->where('created_at', '>=', $validated['date_from']);
        }

        if (isset($validated['date_to'])) {
            $query->where('created_at', '<=', $validated['date_to']);
        }

        $limit = (int) ($validated['limit'] ?? 25);
        $page = (int) ($validated['page'] ?? 1);

        $paginator = $query->paginate(perPage: $limit, page: $page);

        return new JsonResponse([
            'data' => TransactionResource::collection($paginator->items())->toArray($request),
            'meta' => [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $merchantId = $this->requireMerchantId($request);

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

    private function requireMerchantId(Request $request): int
    {
        $user = $request->user();
        if ($user === null || $user->merchant_id === null) {
            throw new NotFound('Merchant context missing.');
        }

        return (int) $user->merchant_id;
    }
}
