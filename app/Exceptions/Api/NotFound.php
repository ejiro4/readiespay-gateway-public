<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class NotFound extends ApiException
{
    public function errorCode(): string
    {
        return 'NOT_FOUND';
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
