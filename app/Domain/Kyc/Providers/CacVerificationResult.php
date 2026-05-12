<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

final readonly class CacVerificationResult
{
    public function __construct(
        public bool $matched,
        public ?string $registeredName = null,
        public ?string $cacClass = null,
        public ?string $registrationDate = null,
        public ?string $reason = null,
        public string $provider = 'stub',
    ) {}

    public static function matched(string $registeredName, ?string $cacClass = null, ?string $registrationDate = null, string $provider = 'stub'): self
    {
        return new self(true, $registeredName, $cacClass, $registrationDate, null, $provider);
    }

    public static function mismatched(string $reason, string $provider = 'stub'): self
    {
        return new self(false, null, null, null, $reason, $provider);
    }
}
