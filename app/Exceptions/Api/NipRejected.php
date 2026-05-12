<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class NipRejected extends ApiException
{
    public function errorCode(): string
    {
        return 'NIP_REJECTED';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
