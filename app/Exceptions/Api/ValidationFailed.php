<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class ValidationFailed extends ApiException
{
    public function errorCode(): string
    {
        return 'VALIDATION_FAILED';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
