<?php

namespace App\Services\Billing\Checkout;

final class CartLine
{
    public function __construct(
        public readonly string $name,
        public readonly int $unitMinor,
        public readonly int $quantity,
    ) {}

    public function totalMinor(): int
    {
        return $this->unitMinor * $this->quantity;
    }
}
