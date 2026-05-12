<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Money\Money as BrickMoney;

final class Money
{
    private function __construct(private readonly BrickMoney $inner)
    {
    }

    public static function ofMinor(int $minor, string $currency): self
    {
        return new self(BrickMoney::ofMinor($minor, $currency));
    }

    public function getMinorAmount(): int
    {
        return $this->inner->getMinorAmount()->toInt();
    }

    public function currency(): string
    {
        return $this->inner->getCurrency()->getCurrencyCode();
    }

    public function minus(self $other): self
    {
        return new self($this->inner->minus($other->inner));
    }

    public function plus(self $other): self
    {
        return new self($this->inner->plus($other->inner));
    }

    public function isZero(): bool
    {
        return $this->inner->isZero();
    }

    public function isNegative(): bool
    {
        return $this->inner->isNegative();
    }

    public function equals(self $other): bool
    {
        return $this->currency() === $other->currency()
            && $this->getMinorAmount() === $other->getMinorAmount();
    }

    public function __toString(): string
    {
        return (string) $this->inner;
    }
}
