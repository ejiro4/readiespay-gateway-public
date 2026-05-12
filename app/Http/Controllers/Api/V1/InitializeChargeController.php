<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ledger\Models\Transaction;
use App\Domain\Rails\Sandbox\InitializeChargeResult;
use App\Domain\Rails\Sandbox\SandboxChargeService;
use App\Exceptions\Api\IdempotencyKeyMisuseException;
use App\Exceptions\Api\LiveModeUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\InitializeChargeRequest;
use App\Support\CanonicalJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class InitializeChargeController extends Controller
{
    public function __construct(
        private readonly SandboxChargeService $sandbox,
    ) {
    }

    public function store(InitializeChargeRequest $request): JsonResponse
    {
        $environment = (string) $request->attributes->get('api_key_environment');
        $merchantId = (int) $request->attributes->get('merchant_id');

        if ($environment !== 'sandbox') {
            throw new LiveModeUnavailable('Live mode is not yet available. Use sandbox keys (`sk_test_*`) to integrate against the mock collections layer.');
        }

        $validated = $request->validated();
        $idempotencyKey = $request->headers->get('Idempotency-Key');
        $requestHash = $idempotencyKey !== null
            ? hash('sha256', CanonicalJson::encode($validated))
            : null;

        if ($idempotencyKey !== null) {
            $cached = $this->lookupIdempotent($merchantId, $idempotencyKey, $requestHash);
            if ($cached !== null) {
                return new JsonResponse($cached, 201);
            }
        }

        $result = $this->sandbox->initialize($merchantId, $validated, $idempotencyKey);
        $body = $this->buildResponseBody($result);

        if ($idempotencyKey !== null) {
            $this->persistIdempotencyRecord(
                merchantId: $merchantId,
                key: $idempotencyKey,
                requestHash: (string) $requestHash,
                transaction: $result->transaction,
                body: $body,
            );
        }

        return new JsonResponse($body, 201);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lookupIdempotent(int $merchantId, string $key, ?string $requestHash): ?array
    {
        $row = DB::table('idempotency_keys')
            ->where('merchant_id', $merchantId)
            ->where('key_value', $key)
            ->first();

        if ($row === null) {
            return null;
        }

        if ($requestHash !== null && $row->request_hash !== $requestHash) {
            throw new IdempotencyKeyMisuseException('Idempotency key was reused with a different payload.');
        }

        if (is_string($row->response_snapshot)) {
            $decoded = json_decode($row->response_snapshot, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistIdempotencyRecord(int $merchantId, string $key, string $requestHash, Transaction $transaction, array $body): void
    {
        DB::table('idempotency_keys')->insertOrIgnore([
            'merchant_id' => $merchantId,
            'key_value' => $key,
            'request_hash' => $requestHash,
            'transaction_id' => $transaction->id,
            'response_snapshot' => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponseBody(InitializeChargeResult $r): array
    {
        $body = [
            'reference' => $r->transaction->reference,
            'status' => 'pending',
            'rail' => $r->transaction->rail,
            'expires_at' => $r->expiresAt,
        ];

        if ($r->authorizationUrl !== null) {
            $body['authorization_url'] = $r->authorizationUrl;
        }
        if ($r->virtualAccount !== null) {
            $body['virtual_account'] = $r->virtualAccount;
        }
        if ($r->ussdCode !== null) {
            $body['ussd_code'] = $r->ussdCode;
        }
        if ($r->qrPayload !== null) {
            $body['qr_payload'] = $r->qrPayload;
        }

        return $body;
    }
}
