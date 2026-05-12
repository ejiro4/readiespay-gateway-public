<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Ledger\Models\Transaction;
use App\Domain\Merchants\Models\MerchantWebhook;
use App\Domain\Webhooks\WebhookDispatcher;
use App\Http\Resources\V1\TransactionResource;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class DispatchSandboxChargeWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [5, 30, 120, 600, 3600];

    public function __construct(
        public readonly int $transactionId,
        public readonly string $outcomeKind,
        public readonly ?string $errorCode = null,
        public readonly ?string $failureReason = null,
    ) {
    }

    public function handle(WebhookDispatcher $dispatcher): void
    {
        $tx = Transaction::query()->find($this->transactionId);
        if ($tx === null) {
            return;
        }

        $alreadyDelivered = (bool) (($tx->metadata['sandbox_webhook_delivered_at'] ?? null) !== null
            && in_array($tx->status, ['success', 'failed', 'reversed'], true));

        if (! $alreadyDelivered) {
            $this->applyTerminalStatus($tx);
        }

        $event = $tx->status === 'success' ? 'charge.success' : 'charge.failed';
        $payload = [
            'event' => $event,
            'data' => (new TransactionResource($tx))->toArray(Request::create('/')),
        ];

        $webhook = MerchantWebhook::query()->where('merchant_id', $tx->merchant_id)->first();

        if ($webhook === null) {
            // No subscriber configured — still mark settled so polling works.
            $this->stampDelivery($tx, attempted: false, status: null);

            return;
        }

        $result = $dispatcher->deliver(
            url: (string) $webhook->url,
            secret: (string) $webhook->signing_secret,
            payload: $payload,
        );

        $webhook->forceFill([
            'last_delivered_at' => now(),
            'last_response_status' => $result->status,
        ])->save();

        $this->stampDelivery($tx, attempted: true, status: $result->status);

        if ($result->status === null || $result->status >= 500) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 3600);
        }
    }

    private function applyTerminalStatus(Transaction $tx): void
    {
        $isSuccess = in_array($this->outcomeKind, ['success', 'pending_then_success'], true);
        $finalStatus = $isSuccess ? 'success' : 'failed';

        $tx->forceFill([
            'status' => $finalStatus,
            'error_code' => $isSuccess ? null : $this->errorCode,
            'failure_reason' => $isSuccess ? null : $this->failureReason,
            'posted_at' => $isSuccess ? now() : null,
        ])->save();
    }

    private function stampDelivery(Transaction $tx, bool $attempted, ?int $status): void
    {
        $metadata = $tx->metadata ?? [];
        $metadata['sandbox_webhook_delivered_at'] = now()->toIso8601String();
        $metadata['sandbox_webhook_attempted'] = $attempted;
        $metadata['sandbox_webhook_last_status'] = $status;
        $tx->forceFill(['metadata' => $metadata])->save();
    }
}
