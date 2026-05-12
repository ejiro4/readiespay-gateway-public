<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\SandboxCheckoutAlreadySubmitted;
use App\Jobs\DispatchSandboxChargeWebhook;
use Illuminate\Support\Facades\DB;

final class SandboxCheckoutService
{
    public function __construct(
        private readonly OutcomeResolver $resolver,
        private readonly SandboxChargeService $charges,
    ) {
    }

    /**
     * @return array{outcome: SandboxOutcome, transaction: Transaction, otp_required: bool}
     */
    public function submitCard(string $reference, string $pan): array
    {
        [$tx, $state] = $this->loadCardCharge($reference);

        if ($state->terminal) {
            throw new SandboxCheckoutAlreadySubmitted('This sandbox checkout session has already been completed.');
        }

        $outcome = $this->resolver->resolveForCard($pan, (int) $tx->gross_amount_minor);
        $panNormalized = preg_replace('/\D+/', '', $pan) ?? '';
        $lastFour = substr($panNormalized, -4);

        DB::transaction(function () use ($state, $tx, $outcome, $lastFour) {
            $state->forceFill([
                'pan_last_four' => $lastFour,
                'otp_required' => $outcome->otpRequired,
                'terminal' => ! $outcome->otpRequired,
            ])->save();

            // invalid_card never schedules a webhook — surface inline.
            // Other failures: mark transaction failed now (no need to wait).
            if ($outcome->kind === 'invalid_card') {
                return;
            }

            if (! $outcome->otpRequired) {
                $this->charges->scheduleSettlement($tx, $outcome);
            }
        });

        return [
            'outcome' => $outcome,
            'transaction' => $tx,
            'otp_required' => $outcome->otpRequired && ! $outcome->isTerminalFailure(),
        ];
    }

    /**
     * @return array{outcome: SandboxOutcome, transaction: Transaction}
     */
    public function submitOtp(string $reference, string $otp): array
    {
        [$tx, $state] = $this->loadCardCharge($reference);

        if ($state->terminal) {
            throw new SandboxCheckoutAlreadySubmitted('This sandbox checkout session has already been completed.');
        }

        if (! $state->otp_required) {
            throw new SandboxCheckoutAlreadySubmitted('OTP was not requested for this sandbox checkout.');
        }

        $state->forceFill(['otp_attempts' => ($state->otp_attempts ?? 0) + 1])->save();

        if ($otp !== '123456') {
            $outcome = new SandboxOutcome(
                kind: 'failed',
                errorCode: 'invalid_otp',
                failureReason: 'The OTP you entered is incorrect. Use 123456 to simulate success.',
                settleAfterSeconds: 1,
            );
            $state->forceFill(['terminal' => true])->save();
            $this->charges->scheduleSettlement($tx, $outcome);

            return ['outcome' => $outcome, 'transaction' => $tx];
        }

        $outcome = new SandboxOutcome(kind: 'success', settleAfterSeconds: 1);
        $state->forceFill(['terminal' => true])->save();
        $this->charges->scheduleSettlement($tx, $outcome);

        return ['outcome' => $outcome, 'transaction' => $tx];
    }

    public function forceSettle(string $reference, int $merchantId): Transaction
    {
        $tx = Transaction::query()
            ->where('reference', $reference)
            ->where('merchant_id', $merchantId)
            ->where('mode', 'sandbox')
            ->first();

        if ($tx === null) {
            throw new NotFound('Sandbox transaction not found.');
        }

        if (in_array($tx->status, ['success', 'failed', 'reversed'], true)) {
            return $tx;
        }

        $planned = $tx->settings_snapshot['sandbox']['planned_kind'] ?? 'success';
        $errorCode = $tx->settings_snapshot['sandbox']['planned_error_code'] ?? null;

        DispatchSandboxChargeWebhook::dispatchSync(
            transactionId: (int) $tx->id,
            outcomeKind: (string) $planned,
            errorCode: $errorCode,
            failureReason: null,
        );

        return $tx->fresh();
    }

    /**
     * @return array{0: Transaction, 1: SandboxChargeState}
     */
    private function loadCardCharge(string $reference): array
    {
        $tx = Transaction::query()
            ->where('reference', $reference)
            ->where('mode', 'sandbox')
            ->where('rail', 'card')
            ->first();

        if ($tx === null) {
            throw new NotFound('Sandbox checkout session not found.');
        }

        $state = SandboxChargeState::query()->where('transaction_id', $tx->id)->first();
        if ($state === null) {
            throw new NotFound('Sandbox checkout session not found.');
        }

        return [$tx, $state];
    }
}
