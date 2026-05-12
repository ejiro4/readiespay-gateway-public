<?php

declare(strict_types=1);

namespace App\Domain\Merchants\ValueObjects;

final readonly class IssuedApiKey
{
    public function __construct(
        public int $id,
        public string $plaintext,
        public string $prefix,
        public string $lastFour,
        public string $environment,
        public string $keyType,
    ) {
    }
}
