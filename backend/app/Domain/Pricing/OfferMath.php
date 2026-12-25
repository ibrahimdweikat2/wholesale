<?php

namespace App\Domain\Pricing;

use App\Enums\OfferType;
use App\Enums\SellingUnitType;
use App\Models\Offer;
use App\Support\Words;

/**
 * Pure offer formulas from docs/05 §3.3. Unit prices are rounded half-up before multiplying.
 *
 * Every number of an offer (dollars off, minimum, "buy 5") counts what stores order at a time: a dozen or box of hair
 * beads, not one pack of it.
 */
final class OfferMath
{
    /** @param int $lot how many units a store orders at a time: 12 for packs that are sold by the dozen */
    public static function apply(?Offer $offer, int $unitCents, int $qty, SellingUnitType $unitType, int $lot = 1): LinePrice
    {
        return match ($offer?->type) {
            OfferType::Percent => self::flat($offer, $unitCents, $qty, (int) round($unitCents * (10000 - min(10000, $offer->value)) / 10000), $lot),
            OfferType::Amount => self::amount($offer, $unitCents, $qty, $lot),
            OfferType::BuyXGetOne => self::buyXGetOne($offer, $unitCents, $qty, $lot),
            OfferType::CartonPrice => $unitType === SellingUnitType::Carton
                ? self::flat($offer, $unitCents, $qty, $offer->value, $lot)
                : self::regular($unitCents, $qty, $lot),
            null => self::regular($unitCents, $qty, $lot),
        };
    }

    private static function regular(int $unitCents, int $qty, int $lot): LinePrice
    {
        return new LinePrice($qty, $unitCents, $unitCents, $unitCents * $lot, $unitCents * $qty, $unitCents * $qty);
    }

    private static function flat(Offer $offer, int $unitCents, int $qty, int $effective, int $lot): LinePrice
    {
        return new LinePrice($qty, $unitCents, $effective, $effective * $lot, $unitCents * $qty, $effective * $qty, 0, $offer);
    }

    /** "$2 off" is $2 off a dozen. It never makes a product free, for example one that got cheaper after the offer began. */
    private static function amount(Offer $offer, int $unitCents, int $qty, int $lot): LinePrice
    {
        $now = $unitCents * $lot - $offer->value;
        if ($now <= 0) {
            return self::regular($unitCents, $qty, $lot);
        }

        return new LinePrice($qty, $unitCents, (int) round($now / $lot), $now, $unitCents * $qty, (int) round($qty * $now / $lot), 0, $offer);
    }

    private static function buyXGetOne(Offer $offer, int $unitCents, int $qty, int $lot): LinePrice
    {
        $x = max(1, $offer->value);
        $free = intdiv($qty, $lot * ($x + 1)) * $lot;
        $effective = (int) round($unitCents * $x / ($x + 1));

        return new LinePrice($qty, $unitCents, $effective, $effective * $lot, $unitCents * $qty, ($qty - $free) * $unitCents, $free, $offer);
    }

    /** The smallest quantity at which the offer pays off: what cards and the Sales page price it at. */
    public static function unlockQty(Offer $offer, int $lot = 1): int
    {
        return $lot * max(1, $offer->min_qty ?? 1, $offer->type === OfferType::BuyXGetOne ? $offer->value + 1 : 1);
    }

    /** The cart hint for buy-X-get-1 lines (docs/05 §3.3). $word is what buyers count: "dozen", "box of 24", "display". */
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
            return Words::count($free, $word).' free · '.$base;
        }

        return $base;
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n.$suffix;
    }
}
