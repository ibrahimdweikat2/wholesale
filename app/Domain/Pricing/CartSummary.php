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
        public int $minimumCents,
        public int $freeShippingCents,
        public bool $groundOnly,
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
        return $this->subtotalCents >= $this->freeShippingCents;
    }

    /** Ground shipping shown in the cart (checkout may pick another method). */
    public function cartShippingCents(): int
    {
        if ($this->isEmpty() || $this->hasFreeShipping()) {
            return 0;
        }

        return Shipping::cost(ShippingMethod::Ground, $this->subtotalCents);
    }

    /** @return array{title: string, pct: int, note: string, done: bool} */
    public function progress(): array
    {
        if (! $this->meetsMinimum()) {
            $pct = $this->minimumCents > 0 ? (int) min(100, round($this->subtotalCents / $this->minimumCents * 100)) : 100;

            return [
                'title' => 'Minimum order '.Money::format($this->minimumCents),
                'pct' => $pct,
                'note' => 'Add '.Money::format($this->minimumCents - $this->subtotalCents).' more to check out.',
                'done' => false,
            ];
        }

        if ($this->hasFreeShipping()) {
            return ['title' => 'Free shipping unlocked', 'pct' => 100, 'note' => 'Your order ships free.', 'done' => true];
        }

        return [
            'title' => 'Minimum met · free shipping at '.Money::format($this->freeShippingCents),
            'pct' => (int) round($this->subtotalCents / $this->freeShippingCents * 100),
            'note' => 'Add '.Money::format($this->freeShippingCents - $this->subtotalCents).' more for free shipping.',
            'done' => true,
        ];
    }
}
