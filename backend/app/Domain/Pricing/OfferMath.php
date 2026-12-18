<?php

namespace App\Domain\Pricing;

use App\Enums\OfferType;
use App\Enums\SellingUnitType;
use App\Models\Offer;

/** Pure offer formulas from docs/05 §3.3. Unit prices are rounded half-up before multiplying. */
final class OfferMath
{
    /** @param int $lot what counts as "one" in "buy X, get 1": 12 when the unit is sold by the dozen */
    public static function apply(?Offer $offer, int $unitCents, int $qty, SellingUnitType $unitType, int $lot = 1): LinePrice
    {
        $regular = $unitCents * $qty;

        if ($offer === null) {
            return new LinePrice($qty, $unitCents, $unitCents, $regular, $regular);
        }

        return match ($offer->type) {
            OfferType::Percent => self::flat($offer, $unitCents, $qty, (int) round($unitCents * (10000 - min(10000, $offer->value)) / 10000)),
            OfferType::Amount => self::flat($offer, $unitCents, $qty, max(0, $unitCents - $offer->value)),
            OfferType::BuyXGetOne => self::buyXGetOne($offer, $unitCents, $qty, $lot),
            OfferType::CartonPrice => $unitType === SellingUnitType::Carton
                ? self::flat($offer, $unitCents, $qty, $offer->value)
                : new LinePrice($qty, $unitCents, $unitCents, $regular, $regular),
        };
    }

    private static function flat(Offer $offer, int $unitCents, int $qty, int $effective): LinePrice
    {
        return new LinePrice($qty, $unitCents, $effective, $unitCents * $qty, $effective * $qty, 0, $offer);
    }

    private static function buyXGetOne(Offer $offer, int $unitCents, int $qty, int $lot): LinePrice
    {
        $x = max(1, $offer->value);
        $free = intdiv($qty, $lot * ($x + 1)) * $lot;
        $effective = (int) round($unitCents * $x / ($x + 1));

        return new LinePrice($qty, $unitCents, $effective, $unitCents * $qty, ($qty - $free) * $unitCents, $free, $offer);
    }

    /** The smallest quantity at which the offer pays off: what cards and the Sales page price it at. */
    public static function unlockQty(Offer $offer, int $lot = 1): int
    {
        return max(1, $offer->min_qty ?? 1, $offer->type === OfferType::BuyXGetOne ? ($offer->value + 1) * $lot : 1);
    }

    /** The cart hint for buy-X-get-1 lines (docs/05 §3.3). $word is "dozen" for units sold by the dozen. */
    public static function hint(LinePrice $price, string $word, int $lot = 1): ?string
    {
        $offer = $price->offer;
        if ($offer === null || $offer->type !== OfferType::BuyXGetOne) {
            return null;
        }
        $x = max(1, $offer->value);
        $base = 'every '.self::ordinal($x + 1).' '.$word.' is free';
        if (intdiv($price->quantity, $lot) % ($x + 1) === $x) {
            return $word === 'dozen' ? 'add 1 more dozen and it is free' : 'add 1 more and it is free';
        }
        $free = intdiv($price->freeUnits, $lot);
        if ($free > 0) {
            return $free.' '.$word.($free === 1 || $word === 'dozen' ? '' : 's').' free · '.$base;
        }

        return $base;
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n.$suffix;
    }
}
