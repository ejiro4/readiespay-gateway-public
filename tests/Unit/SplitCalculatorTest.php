<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Splits\SplitCalculator;
use PHPUnit\Framework\TestCase;

final class SplitCalculatorTest extends TestCase
{
    public function test_bearer_account_merchant_eats_fee(): void
    {
        // ₦10,000 gross, ₦150 fee. One 20% subaccount. Merchant keeps residual.
        $b = SplitCalculator::compute(
            grossMinor: 1_000_000,
            feeMinor: 15_000,
            bearerType: 'account',
            bearerSubaccountId: null,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'percentage', 'value' => 2000, 'label' => 'Vendor'],
            ],
        );

        $this->assertSame(1_000_000, $b->grossMinor);
        $this->assertSame(800_000, $b->merchantGrossMinor);
        $this->assertSame(15_000, $b->merchantFeeBorneMinor);
        $this->assertSame(785_000, $b->merchantNetMinor);
        $this->assertCount(1, $b->lines);
        $this->assertSame(200_000, $b->lines[0]->rawMinor);
        $this->assertSame(0, $b->lines[0]->feeBorneMinor);
        $this->assertSame(200_000, $b->lines[0]->netMinor);
    }

    public function test_bearer_subaccount_specific_entry_eats_fee(): void
    {
        $b = SplitCalculator::compute(
            grossMinor: 1_000_000,
            feeMinor: 15_000,
            bearerType: 'subaccount',
            bearerSubaccountId: 1,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'percentage', 'value' => 2000, 'label' => 'Vendor'],
            ],
        );

        $this->assertSame(200_000 - 15_000, $b->lines[0]->netMinor);
        $this->assertSame(15_000, $b->lines[0]->feeBorneMinor);
        $this->assertSame(0, $b->merchantFeeBorneMinor);
        $this->assertSame(800_000, $b->merchantNetMinor);
    }

    public function test_bearer_all_prorated(): void
    {
        // ₦10,000 gross, ₦100 fee. Two subaccounts: 30% and 20%.
        // Split sum = 50% of gross = 500,000. Fee 10,000 prorated:
        //   entry 30%: (300,000 * 10,000) / 500,000 = 6,000
        //   entry 20%: (200,000 * 10,000) / 500,000 = 4,000
        // Merchant keeps 500,000 residual with no fee.
        $b = SplitCalculator::compute(
            grossMinor: 1_000_000,
            feeMinor: 10_000,
            bearerType: 'all',
            bearerSubaccountId: null,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'percentage', 'value' => 3000, 'label' => 'A'],
                ['subaccount_id' => 2, 'mode' => 'percentage', 'value' => 2000, 'label' => 'B'],
            ],
        );

        $this->assertSame(6_000, $b->lines[0]->feeBorneMinor);
        $this->assertSame(4_000, $b->lines[1]->feeBorneMinor);
        $this->assertSame(300_000 - 6_000, $b->lines[0]->netMinor);
        $this->assertSame(200_000 - 4_000, $b->lines[1]->netMinor);
        $this->assertSame(0, $b->merchantFeeBorneMinor);
        $this->assertSame(500_000, $b->merchantNetMinor);
    }

    public function test_flat_mode_deducts_fixed_amount(): void
    {
        // ₦10,000 gross. Flat ₦2,500 to subaccount. Merchant keeps ₦7,500 (minus ₦150 fee).
        $b = SplitCalculator::compute(
            grossMinor: 1_000_000,
            feeMinor: 15_000,
            bearerType: 'account',
            bearerSubaccountId: null,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'flat', 'value' => 250_000, 'label' => 'Platform'],
            ],
        );

        $this->assertSame(250_000, $b->lines[0]->rawMinor);
        $this->assertSame(250_000, $b->lines[0]->netMinor);
        $this->assertSame(750_000, $b->merchantGrossMinor);
        $this->assertSame(735_000, $b->merchantNetMinor);
    }

    public function test_splits_exceeding_gross_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SplitCalculator::compute(
            grossMinor: 100_000,
            feeMinor: 0,
            bearerType: 'account',
            bearerSubaccountId: null,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'flat', 'value' => 200_000, 'label' => null],
            ],
        );
    }

    public function test_prorate_remainder_goes_to_merchant(): void
    {
        // Contrived: integer division rounds each share down; the rounding remainder
        // should land on the merchant side so totals add up exactly to feeMinor.
        $b = SplitCalculator::compute(
            grossMinor: 100,
            feeMinor: 7, // hard to divide neatly
            bearerType: 'all',
            bearerSubaccountId: null,
            entries: [
                ['subaccount_id' => 1, 'mode' => 'percentage', 'value' => 3333, 'label' => null],
                ['subaccount_id' => 2, 'mode' => 'percentage', 'value' => 3333, 'label' => null],
            ],
        );

        // Sum of fees borne equals the original feeMinor.
        $borne = $b->merchantFeeBorneMinor
            + $b->lines[0]->feeBorneMinor
            + $b->lines[1]->feeBorneMinor;
        $this->assertSame(7, $borne);
    }

    public function test_bearer_subaccount_missing_from_entries_falls_back_to_merchant(): void
    {
        $b = SplitCalculator::compute(
            grossMinor: 1_000_000,
            feeMinor: 10_000,
            bearerType: 'subaccount',
            bearerSubaccountId: 99, // not in entries
            entries: [
                ['subaccount_id' => 1, 'mode' => 'percentage', 'value' => 2000, 'label' => null],
            ],
        );

        $this->assertSame(10_000, $b->merchantFeeBorneMinor);
        $this->assertSame(0, $b->lines[0]->feeBorneMinor);
    }
}
