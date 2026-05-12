<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

final readonly class BvnVerificationResult
{
    public function __construct(
        public bool $matched,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public ?string $reason = null,
        public string $provider = 'stub',
    ) {}

    public static function matched(string $firstName, string $lastName, ?string $phone = null, string $provider = 'stub'): self
    {
        return new self(true, $firstName, $lastName, $phone, null, $provider);
    }

    public static function mismatched(string $reason, string $provider = 'stub'): self
    {
        return new self(false, null, null, null, $reason, $provider);
    }
}
