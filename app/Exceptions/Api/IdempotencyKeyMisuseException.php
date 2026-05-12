<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class IdempotencyKeyMisuseException extends ApiException
{
    public function errorCode(): string
    {
        return 'IDEMPOTENCY_KEY_MISUSE';
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
