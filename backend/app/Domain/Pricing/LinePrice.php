<?php

namespace App\Domain\Pricing;

use App\Models\Offer;

/** The price of one cart line after the best eligible offer (docs/05 §3). */
final readonly class LinePrice
{
    public function __construct(
        public int $quantity,
        public int $unitPriceCents,
        public int $effectiveUnitCents,
        /** What one dozen, box or bottle costs now. For beads not always 12 × the rounded price of a pack. */
        public int $lotCents,
        public int $regularCents,
        public int $totalCents,
        public int $freeUnits = 0,
        public ?Offer $offer = null,
    ) {}

    public function savingCents(): int
    {
        return max(0, $this->regularCents - $this->totalCents);
    }
}
