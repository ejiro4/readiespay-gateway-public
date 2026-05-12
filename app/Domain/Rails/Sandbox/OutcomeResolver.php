<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

/**
 * Pure deterministic mapping from request inputs to a sandbox outcome.
 *
 * The full magic-input table is documented in `docs/SANDBOX_TESTING.md`.
 * Keep that doc and these constants in lock-step.
 */
final class OutcomeResolver
{
    /** @var array<int, array{kind: string, error_code?: string, failure_reason?: string}> */
    private const MAGIC_AMOUNTS = [
        100000 => ['kind' => 'success'],
        100001 => ['kind' => 'failed', 'error_code' => 'insufficient_funds', 'failure_reason' => 'Insufficient funds in customer account.'],
        100002 => ['kind' => 'pending_then_success'],
        100003 => ['kind' => 'abandoned', 'error_code' => 'abandoned', 'failure_reason' => 'Customer abandoned the payment.'],
        100004 => ['kind' => 'failed', 'error_code' => 'processing_error', 'failure_reason' => 'Sandbox simulated processor error. Retry with a fresh idempotency key.'],
    ];

    /** @var array<string, array{kind: string, error_code?: string, failure_reason?: string, otp_required?: bool}> */
    private const MAGIC_PANS = [
        '4084084084084081' => ['kind' => 'success'],
        '5060666666666666666' => ['kind' => 'failed', 'error_code' => 'do_not_honour', 'failure_reason' => 'Card issuer declined the transaction.'],
        '4111111111111111' => ['kind' => 'failed', 'error_code' => 'insufficient_funds', 'failure_reason' => 'Insufficient funds on card.'],
        '5060000000000000008' => ['kind' => 'invalid_card', 'error_code' => 'invalid_card', 'failure_reason' => 'The submitted card number is not valid.'],
        '4084000000004081' => ['kind' => 'success', 'otp_required' => true],
    ];

    public function resolveForInitialize(string $rail, int $amountMinor): SandboxOutcome
    {
        // Card initialize is always 'pending' until the customer submits a PAN
        // on the sandbox checkout endpoint. The actual outcome is decided there.
        if ($rail === 'card') {
            return new SandboxOutcome(kind: 'pending_then_success');
        }

        return $this->fromMagicAmount($amountMinor);
    }

    public function resolveForCard(string $pan, int $amountMinor): SandboxOutcome
    {
        $normalized = preg_replace('/\D+/', '', $pan) ?? '';

        if (isset(self::MAGIC_PANS[$normalized])) {
            $cfg = self::MAGIC_PANS[$normalized];

            return new SandboxOutcome(
                kind: $cfg['kind'],
                errorCode: $cfg['error_code'] ?? null,
                failureReason: $cfg['failure_reason'] ?? null,
                settleAfterSeconds: 1,
                otpRequired: $cfg['otp_required'] ?? false,
            );
        }

        // Non-magic PAN falls through to amount-based override, default success.
        return $this->fromMagicAmount($amountMinor, defaultSettleSeconds: 1);
    }

    private function fromMagicAmount(int $amountMinor, int $defaultSettleSeconds = 3): SandboxOutcome
    {
        if (! isset(self::MAGIC_AMOUNTS[$amountMinor])) {
            return new SandboxOutcome(
                kind: 'success',
                settleAfterSeconds: $defaultSettleSeconds,
            );
        }

        $cfg = self::MAGIC_AMOUNTS[$amountMinor];
        $kind = $cfg['kind'];

        return new SandboxOutcome(
            kind: $kind,
            errorCode: $cfg['error_code'] ?? null,
            failureReason: $cfg['failure_reason'] ?? null,
            settleAfterSeconds: match ($kind) {
                'pending_then_success' => 5,
                'abandoned' => 60,
                default => $defaultSettleSeconds,
            },
        );
    }
}
