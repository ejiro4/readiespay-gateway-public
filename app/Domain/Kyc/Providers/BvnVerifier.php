<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

interface BvnVerifier
{
    /**
     * Run a BVN-to-name match. Implementations hit NIBSS/Dojah in prod;
     * the stub in dev/test returns deterministic results for known fixtures.
     */
    public function verify(string $bvn, ?string $expectedFirstName = null, ?string $expectedLastName = null): BvnVerificationResult;
}
