<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use DomainException;

final class UnbalancedTransactionException extends DomainException
{
    public function __construct(
        public readonly int $debitsTotal,
        public readonly int $creditsTotal,
    ) {
        parent::__construct(sprintf(
            'Unbalanced transaction: debits=%d credits=%d diff=%d',
            $debitsTotal,
            $creditsTotal,
            $debitsTotal - $creditsTotal,
        ));
    }
}
