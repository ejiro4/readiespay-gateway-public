<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class RateLimited extends ApiException
{
    public function errorCode(): string
    {
        return 'RATE_LIMITED';
    }

    public function httpStatus(): int
    {
        return 429;
    }
}
