<?php

namespace App\Domain\Pricing;

use App\Enums\ShippingMethod;
use App\Support\Money;

final readonly class CartSummary
{
    /** @param list<PricedLine> $lines */
    public function __construct(
        public array $lines,
        public int $regularCents,
        public int $discountCents,
        public int $subtotalCents,
        /** 0: no minimum. */
        public int $minimumCents,
        /** Null: shipping is never free. */
        public ?int $freeShippingCents,
        public bool $groundOnly,
        /** Only products with free shipping: ground, at no cost, and the buyer is not asked how to send it. */
        public bool $shipsFree,
    ) {}

    public function isEmpty(): bool
    {
        return count($this->lines) === 0;
    }

    public function meetsMinimum(): bool
    {
        return $this->subtotalCents >= $this->minimumCents && ! $this->isEmpty();
    }

    public function hasFreeShipping(): bool
    {
        return $this->freeShippingCents !== null && $this->subtotalCents >= $this->freeShippingCents;
    }

    /** Ground shipping shown in the cart (checkout may pick another method). */
    public function cartShippingCents(): int
    {
        return $this->isEmpty() ? 0 : $this->shippingCents(ShippingMethod::Ground);
    }

    public function shippingCents(ShippingMethod $method): int
    {
        return $this->shipsFree ? 0 : Shipping::cost($method, $this->subtotalCents);
    }

    /**
     * What the buyer can choose from at checkout. Empty when there is nothing to choose.
     *
     * @return list<array{id: string, name: string, sub: string, cents: int, price: string}>
     */
    public function deliveryOptions(): array
    {
        return $this->shipsFree ? [] : Shipping::options($this->subtotalCents, $this->groundOnly);
    }

    /** What a buyer reads when the order is still too small. */
    public function missingText(): string
    {
        return 'Add '.Money::format($this->minimumCents - $this->subtotalCents).' more to check out.';
    }
}
