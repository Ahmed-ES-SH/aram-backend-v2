<?php

namespace App\Services\Billing\Checkout;

/**
 * What the buyer is paying for, priced on the server.
 *
 * $items keeps the shape the fulfillment services read from provisional data.
 */
final class CheckoutCart
{
    /**
     * @param  array<CartLine>  $lines
     * @param  array<string, mixed>|null  $newServiceOrder  attributes for the service order a 'service' purchase creates
     */
    public function __construct(
        public readonly string $dataType,
        public readonly string $currency,
        public readonly array $lines,
        public readonly array $items,
        public readonly int $discountMinor = 0,
        public readonly ?string $refCode = null,
        public readonly ?int $existingOrderId = null,
        public readonly ?array $newServiceOrder = null,
    ) {}

    public function withDiscount(int $discountMinor, string $refCode): self
    {
        return new self($this->dataType, $this->currency, $this->lines, $this->items, $discountMinor, $refCode, $this->existingOrderId, $this->newServiceOrder);
    }

    public function subtotalMinor(): int
    {
        return array_sum(array_map(fn (CartLine $line) => $line->totalMinor(), $this->lines));
    }

    public function totalMinor(): int
    {
        return max(0, $this->subtotalMinor() - $this->discountMinor);
    }
}
