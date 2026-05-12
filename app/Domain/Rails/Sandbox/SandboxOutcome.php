<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

final class SandboxOutcome
{
    /**
     * @param  'success'|'failed'|'pending_then_success'|'abandoned'|'invalid_card'  $kind
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?string $errorCode = null,
        public readonly ?string $failureReason = null,
        public readonly int $settleAfterSeconds = 3,
        public readonly bool $otpRequired = false,
    ) {
    }

    public function isTerminalFailure(): bool
    {
        return in_array($this->kind, ['failed', 'invalid_card', 'abandoned'], true);
    }

    public function isSuccess(): bool
    {
        return $this->kind === 'success' || $this->kind === 'pending_then_success';
    }

    public function isPending(): bool
    {
        return $this->kind === 'pending_then_success' || $this->kind === 'abandoned';
    }
}
