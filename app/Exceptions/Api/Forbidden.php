<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class Forbidden extends ApiException
{
    public function errorCode(): string
    {
        return 'FORBIDDEN';
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
