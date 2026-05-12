<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Providers;

/**
 * Test-only BVN verifier that pattern-matches on the trailing digit to decide
 * outcomes. Real rails (Dojah/NIBSS) go through a separate implementation.
 *
 *   BVN ending in 0 → mismatched (lets us exercise rejection paths)
 *   BVN ending in 9 → service error (simulated upstream failure)
 *   Anything else   → matched, with synthetic names derived from the BVN
 */
final class StubBvnVerifier implements BvnVerifier
{
    public function verify(string $bvn, ?string $expectedFirstName = null, ?string $expectedLastName = null): BvnVerificationResult
    {
        $last = substr($bvn, -1);

        if ($last === '0') {
            return BvnVerificationResult::mismatched('BVN does not match provided name.');
        }

        if ($last === '9') {
            return BvnVerificationResult::mismatched('Upstream BVN service unavailable. Retry shortly.');
        }

        // Synthesise deterministic names so tests can assert against them.
        $suffix = substr($bvn, -4);

        return BvnVerificationResult::matched(
            firstName: $expectedFirstName ?? 'Test',
            lastName: $expectedLastName ?? 'Merchant'.$suffix,
        );
    }
}
