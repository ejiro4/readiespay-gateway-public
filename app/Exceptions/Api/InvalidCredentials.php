<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class InvalidCredentials extends ApiException
{
    public function errorCode(): string
    {
        return 'INVALID_CREDENTIALS';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
