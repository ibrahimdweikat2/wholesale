<?php

namespace App\Domain\Pricing;

use App\Enums\OfferType;
use App\Enums\SellingUnitType;
use App\Models\Offer;

/** Pure offer formulas from docs/05 §3.3. Unit prices are rounded half-up before multiplying. */
final class OfferMath
{
    public static function apply(?Offer $offer, int $unitCents, int $qty, SellingUnitType $unitType): LinePrice
    {
        $regular = $unitCents * $qty;

        if ($offer === null) {
            return new LinePrice($qty, $unitCents, $unitCents, $regular, $regular);
        }

        return match ($offer->type) {
            OfferType::Percent => self::flat($offer, $unitCents, $qty, (int) round($unitCents * (10000 - min(10000, $offer->value)) / 10000)),
            OfferType::Amount => self::flat($offer, $unitCents, $qty, max(0, $unitCents - $offer->value)),
            OfferType::BuyXGetOne => self::buyXGetOne($offer, $unitCents, $qty),
            OfferType::CartonPrice => $unitType === SellingUnitType::Carton
                ? self::flat($offer, $unitCents, $qty, $offer->value)
                : new LinePrice($qty, $unitCents, $unitCents, $regular, $regular),
        };
    }

    private static function flat(Offer $offer, int $unitCents, int $qty, int $effective): LinePrice
    {
        return new LinePrice($qty, $unitCents, $effective, $unitCents * $qty, $effective * $qty, 0, $offer);
    }

    private static function buyXGetOne(Offer $offer, int $unitCents, int $qty): LinePrice
    {
        $x = max(1, $offer->value);
        $free = intdiv($qty, $x + 1);
        $effective = (int) round($unitCents * $x / ($x + 1));

        return new LinePrice($qty, $unitCents, $effective, $unitCents * $qty, ($qty - $free) * $unitCents, $free, $offer);
    }

    /** The cart hint for buy-X-get-1 lines (docs/05 §3.3). */
    public static function hint(LinePrice $price, string $unitWord): ?string
    {
        $offer = $price->offer;
        if ($offer === null || $offer->type !== OfferType::BuyXGetOne) {
            return null;
        }
        $x = max(1, $offer->value);
        $nth = self::ordinal($x + 1);
        $base = 'every '.$nth.' '.$unitWord.' is free';
        if ($price->quantity % ($x + 1) === $x) {
            return 'add 1 more and it is free';
        }
        if ($price->freeUnits > 0) {
            return $price->freeUnits.' '.$unitWord.($price->freeUnits === 1 ? '' : 's').' free · '.$base;
        }

        return $base;
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n.$suffix;
    }
}
