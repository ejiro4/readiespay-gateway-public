<?php

declare(strict_types=1);

namespace App\Exceptions\Api;

final class CardDeclined extends ApiException
{
    public function errorCode(): string
    {
        return 'CARD_DECLINED';
    }

    public function httpStatus(): int
    {
        return 402;
    }
}
