<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use DomainException;

final class IdempotencyKeyMisuseException extends DomainException
{
    public function __construct(public readonly string $key)
    {
        parent::__construct("Idempotency key reused with a different request hash: {$key}");
    }
}
