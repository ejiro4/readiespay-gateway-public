<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class LiveModeUnavailable extends ApiException
{
    public function errorCode(): string
    {
        return 'LIVE_MODE_UNAVAILABLE';
    }

    public function httpStatus(): int
    {
        return 503;
    }
}
