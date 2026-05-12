<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class Unauthorized extends ApiException
{
    public function errorCode(): string
    {
        return 'UNAUTHORIZED';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
