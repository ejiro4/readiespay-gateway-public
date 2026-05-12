<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

interface CacVerifier
{
    /**
     * Look up a CAC registration. Real rails will call CAC's API; the stub
     * returns deterministic results for tests.
     *
     * @param  string  $cacNumber  RC or BN number (digits only).
     * @param  string  $cacClass   One of BN | LTD | PLC | LLP.
     * @param  string|null  $expectedRegisteredName  When supplied, the provider
     *                                                 may compare it to the
     *                                                 record on file.
     */
    public function verify(string $cacNumber, string $cacClass, ?string $expectedRegisteredName = null): CacVerificationResult;
}
