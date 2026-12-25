<?php

namespace App\Enums;

/** How a category is sold by the dozen (docs/05 §4). A product may put another number than 12 in its dozen. */
enum DozenMode: string
{
    /** Not by the dozen: each product has its own selling units. */
    case Off = 'off';

    /** One dozen is the unit: one price for its 12 pieces, ordered 1, 2, 3 (lip gloss, lip oil). */
    case Whole = 'whole';

    /** Priced per piece or pack, ordered 12 of a color at a time (hair beads). */
    case Each = 'each';

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Any unit',
            self::Whole => 'Dozen, one price for 12',
            self::Each => '12 at a time, priced each',
        };
    }

    /** Pieces inside the selling unit, so inside its price. */
    public function baseQty(int $box = 12): int
    {
        return $this === self::Whole ? $box : 1;
    }

    public function step(int $box = 12): int
    {
        return $this === self::Each ? $box : 1;
    }
}
