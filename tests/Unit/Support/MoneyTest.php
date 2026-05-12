<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Money;
use Brick\Money\Exception\MoneyMismatchException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_of_minor_round_trips_through_get_minor_amount(): void
    {
        $m = Money::ofMinor(1_000_000, 'NGN');
        $this->assertSame(1_000_000, $m->getMinorAmount());
        $this->assertSame('NGN', $m->currency());
    }

    public function test_minus_same_currency(): void
    {
        $gross = Money::ofMinor(1_000_000, 'NGN');
        $fee = Money::ofMinor(25_000, 'NGN');
        $net = $gross->minus($fee);

        $this->assertSame(975_000, $net->getMinorAmount());
        $this->assertSame('NGN', $net->currency());
    }

    public function test_plus_same_currency(): void
    {
        $a = Money::ofMinor(100_000, 'NGN');
        $b = Money::ofMinor(50_000, 'NGN');

        $this->assertSame(150_000, $a->plus($b)->getMinorAmount());
    }

    public function test_cross_currency_minus_rejected(): void
    {
        $this->expectException(MoneyMismatchException::class);

        Money::ofMinor(1_000_000, 'NGN')->minus(Money::ofMinor(1_000, 'USD'));
    }

    public function test_zero_and_negative_detection(): void
    {
        $this->assertTrue(Money::ofMinor(0, 'NGN')->isZero());
        $this->assertTrue(Money::ofMinor(-500, 'NGN')->isNegative());
        $this->assertFalse(Money::ofMinor(1, 'NGN')->isZero());
        $this->assertFalse(Money::ofMinor(1, 'NGN')->isNegative());
    }

    public function test_equality(): void
    {
        $a = Money::ofMinor(500, 'NGN');
        $b = Money::ofMinor(500, 'NGN');
        $c = Money::ofMinor(500, 'USD');
        $d = Money::ofMinor(501, 'NGN');

        $this->assertTrue($a->equals($b));
        $this->assertFalse($a->equals($c));
        $this->assertFalse($a->equals($d));
    }
}
