<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use App\Jobs\DispatchSandboxChargeWebhook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Uid\Ulid as SymfonyUlid;

final class SandboxChargeService
{
    public function __construct(
        private readonly OutcomeResolver $resolver,
    ) {
    }

    /**
     * @param  array{amount_minor: int, currency: string, rail: string, customer_email: string, customer_name?: ?string, customer_phone?: ?string, reference_suffix?: ?string, callback_url?: ?string, metadata?: ?array<string, mixed>}  $input
     */
    public function initialize(int $merchantId, array $input, ?string $idempotencyKey = null): InitializeChargeResult
    {
        $reference = $this->generateReference($input['reference_suffix'] ?? null);
        $rail = $input['rail'];
        $amountMinor = (int) $input['amount_minor'];
        $outcome = $this->resolver->resolveForInitialize($rail, $amountMinor);
        $expiresAt = CarbonImmutable::now()->addMinutes(30);

        $virtualAccount = $rail === 'nip' ? $this->buildVirtualAccount($reference, $amountMinor, $expiresAt) : null;
        $ussdCode = $rail === 'ussd' ? $this->buildUssdCode($reference) : null;
        $qrPayload = $rail === 'qr' ? $this->buildQrPayload($reference, $amountMinor) : null;

        $transaction = DB::transaction(function () use (
            $merchantId, $reference, $rail, $amountMinor, $input, $outcome, $virtualAccount, $ussdCode, $qrPayload, $idempotencyKey
        ) {
            return Transaction::create([
                'reference' => $reference,
                'type' => 'payment',
                'status' => 'pending',
                'merchant_id' => $merchantId,
                'rail' => $rail,
                'mode' => 'sandbox',
                'gross_amount_minor' => $amountMinor,
                'fee_amount_minor' => 0,
                'net_amount_minor' => $amountMinor,
                'currency' => $input['currency'],
                'customer_email' => isset($input['customer_email']) ? strtolower($input['customer_email']) : null,
                'customer_name' => $input['customer_name'] ?? null,
                'customer_phone' => $input['customer_phone'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'external_reference' => 'sandbox:'.$reference,
                'settings_snapshot' => [
                    'sandbox' => [
                        'planned_kind' => $outcome->kind,
                        'planned_error_code' => $outcome->errorCode,
                        'planned_settle_after_seconds' => $outcome->settleAfterSeconds,
                        'rail_artifacts' => array_filter([
                            'virtual_account' => $virtualAccount,
                            'ussd_code' => $ussdCode,
                            'qr_payload' => $qrPayload,
                        ]),
                    ],
                ],
                'metadata' => $input['metadata'] ?? null,
            ]);
        });

        // Card flow waits for the customer to submit a PAN; everything else
        // schedules the webhook now.
        if ($rail !== 'card') {
            $this->scheduleSettlement($transaction, $outcome);
        } else {
            SandboxChargeState::create([
                'transaction_id' => $transaction->id,
            ]);
        }

        return new InitializeChargeResult(
            transaction: $transaction,
            authorizationUrl: $rail === 'card' ? $this->buildAuthorizationUrl($reference) : null,
            virtualAccount: $virtualAccount,
            ussdCode: $ussdCode,
            qrPayload: $qrPayload,
            expiresAt: $expiresAt->toIso8601String(),
        );
    }

    public function scheduleSettlement(Transaction $transaction, SandboxOutcome $outcome): void
    {
        if ($outcome->kind === 'invalid_card') {
            // No webhook for invalid_card — handled inline at PAN submission.
            return;
        }

        $delay = (int) config('sandbox.webhook_delay_seconds', $outcome->settleAfterSeconds);
        $effectiveDelay = max(0, min($outcome->settleAfterSeconds, $delay > 0 ? $delay : $outcome->settleAfterSeconds));

        DispatchSandboxChargeWebhook::dispatch(
            transactionId: (int) $transaction->id,
            outcomeKind: $outcome->kind,
            errorCode: $outcome->errorCode,
            failureReason: $outcome->failureReason,
        )->delay(now()->addSeconds($effectiveDelay));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildVirtualAccount(string $reference, int $amountMinor, CarbonImmutable $expiresAt): array
    {
        $nuban = $this->deterministicNuban($reference);

        return [
            'nuban' => $nuban,
            'bank_code' => '999998',
            'bank_name' => 'Readies Sandbox Bank',
            'mode' => 'dynamic',
            'status' => 'active',
            'customer_ref' => $reference,
            'expected_amount' => [
                'amount_minor' => $amountMinor,
                'currency' => 'NGN',
            ],
            'expires_at' => $expiresAt->toIso8601String(),
            'created_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }

    public function buildUssdCode(string $reference): string
    {
        $shortRef = substr($reference, -6);

        return "*999*{$shortRef}#";
    }

    public function buildQrPayload(string $reference, int $amountMinor): string
    {
        return "READIES|SANDBOX|{$reference}|{$amountMinor}|NGN";
    }

    public function buildAuthorizationUrl(string $reference): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/sandbox/checkout/'.$reference;
    }

    private function deterministicNuban(string $reference): string
    {
        $hex = substr(sha1($reference), 0, 12);
        $num = (int) hexdec($hex);
        $tenDigit = str_pad((string) ($num % 10_000_000_000), 10, '0', STR_PAD_LEFT);

        return $tenDigit;
    }

    private function generateReference(?string $suffix): string
    {
        $base = (string) new SymfonyUlid();

        if ($suffix === null || $suffix === '') {
            return $base;
        }

        // Reference column is char(26). Symfony ULID is 26 chars; the suffix
        // would push it over. Truncate suffix and prepend so the reference
        // still fits — last 26 chars wins.
        $cleanSuffix = preg_replace('/[^A-Za-z0-9_-]/', '', $suffix) ?? '';
        $combined = $base.'_'.$cleanSuffix;

        return substr($combined, 0, 26);
    }

}
