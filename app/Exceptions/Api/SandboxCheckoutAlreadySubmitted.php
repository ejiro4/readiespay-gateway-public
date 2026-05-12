<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class SandboxCheckoutAlreadySubmitted extends ApiException
{
    public function errorCode(): string
    {
        return 'SANDBOX_CHECKOUT_ALREADY_SUBMITTED';
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
