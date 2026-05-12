<?php

declare(strict_types=1);

namespace App\Domain\Splits;

final class SplitCalculator
{
    /**
     * Compute per-recipient amounts for a collected payment.
     *
     * @param  int  $grossMinor      Customer-paid amount (in kobo).
     * @param  int  $feeMinor        Our processing fee (COT) — positive integer.
     * @param  string  $bearerType   'account' | 'subaccount' | 'all'
     * @param  int|null  $bearerSubaccountId  Required when bearerType='subaccount'
     * @param  list<array{subaccount_id:int,mode:string,value:int,label:string|null}>  $entries
     * @return SplitBreakdown
     */
    public static function compute(
        int $grossMinor,
        int $feeMinor,
        string $bearerType,
        ?int $bearerSubaccountId,
        array $entries,
    ): SplitBreakdown {
        if ($grossMinor < 0) {
            throw new \InvalidArgumentException('gross_minor must be >= 0');
        }
        if ($feeMinor < 0) {
            throw new \InvalidArgumentException('fee_minor must be >= 0');
        }

        // Step 1 — raw share per entry, ignoring the fee.
        $rawShares = [];
        $flatTotal = 0;
        foreach ($entries as $i => $e) {
            if ($e['mode'] === 'flat') {
                $amount = (int) $e['value'];
                $flatTotal += $amount;
            } elseif ($e['mode'] === 'percentage') {
                // value is basis points: 10000 = 100%
                $amount = intdiv($grossMinor * (int) $e['value'], 10000);
            } else {
                throw new \InvalidArgumentException('Unknown mode: '.$e['mode']);
            }
            $rawShares[$i] = $amount;
        }

        $splitSum = array_sum($rawShares);
        if ($splitSum > $grossMinor) {
            throw new \InvalidArgumentException(sprintf(
                'split allocations (%d) exceed gross (%d)', $splitSum, $grossMinor
            ));
        }

        // Step 2 — apply fee bearer policy.
        $finalShares = $rawShares;
        $feeRemainder = 0; // the portion of the fee that doesn't fit into a targeted bearer

        if ($bearerType === 'all' && $splitSum > 0) {
            // Prorate fee across entries proportional to their raw share.
            $distributed = 0;
            foreach ($rawShares as $i => $share) {
                $cut = intdiv($share * $feeMinor, $splitSum);
                $finalShares[$i] = $share - $cut;
                $distributed += $cut;
            }
            // Remainder goes to merchant (can't out-charge beyond a share)
            $feeRemainder = $feeMinor - $distributed;
        } elseif ($bearerType === 'subaccount') {
            // Find the targeted entry
            $found = false;
            foreach ($entries as $i => $e) {
                if ((int) $e['subaccount_id'] === $bearerSubaccountId) {
                    $feeBorne = min($feeMinor, $rawShares[$i]);
                    $finalShares[$i] = $rawShares[$i] - $feeBorne;
                    $feeRemainder = $feeMinor - $feeBorne;
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                // Bearer subaccount not in the group — fall back to merchant residual.
                $feeRemainder = $feeMinor;
            }
        } else {
            // bearerType === 'account' — merchant residual eats the whole fee
            $feeRemainder = $feeMinor;
        }

        // Step 3 — merchant residual.
        $paidOut = array_sum($finalShares);
        $merchantGross = $grossMinor - $splitSum;
        $merchantNet = $merchantGross - $feeRemainder;

        $lines = [];
        foreach ($entries as $i => $e) {
            $lines[] = new SplitLine(
                subaccountId: (int) $e['subaccount_id'],
                label: $e['label'] ?? null,
                mode: (string) $e['mode'],
                value: (int) $e['value'],
                rawMinor: (int) $rawShares[$i],
                feeBorneMinor: (int) ($rawShares[$i] - $finalShares[$i]),
                netMinor: (int) $finalShares[$i],
            );
        }

        return new SplitBreakdown(
            grossMinor: $grossMinor,
            feeMinor: $feeMinor,
            bearerType: $bearerType,
            merchantGrossMinor: $merchantGross,
            merchantFeeBorneMinor: $feeRemainder,
            merchantNetMinor: $merchantNet,
            subaccountPayoutMinor: $paidOut,
            lines: $lines,
        );
    }
}
