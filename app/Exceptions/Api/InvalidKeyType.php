<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class InvalidKeyType extends ApiException
{
    public function errorCode(): string
    {
        return 'INVALID_KEY_TYPE';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
