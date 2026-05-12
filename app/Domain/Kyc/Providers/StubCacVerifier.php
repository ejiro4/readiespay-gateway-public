<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

/**
 * Test-only CAC verifier that pattern-matches on the trailing digit of the
 * CAC number to decide outcomes — same playbook as StubBvnVerifier.
 *
 *   number ending in 0 → mismatched
 *   number ending in 9 → upstream service error
 *   anything else      → matched
 *
 * Real rails (CAC API / Dojah / etc.) go through a separate implementation.
 */
final class StubCacVerifier implements CacVerifier
{
    public function verify(string $cacNumber, string $cacClass, ?string $expectedRegisteredName = null): CacVerificationResult
    {
        $last = substr($cacNumber, -1);

        if ($last === '0') {
            return CacVerificationResult::mismatched('CAC record does not match the supplied details.');
        }

        if ($last === '9') {
            return CacVerificationResult::mismatched('Upstream CAC service unavailable. Retry shortly.');
        }

        return CacVerificationResult::matched(
            registeredName: $expectedRegisteredName ?? 'Test '.$cacClass.' '.$cacNumber,
            cacClass: $cacClass,
            registrationDate: '2020-01-01',
        );
    }
}
