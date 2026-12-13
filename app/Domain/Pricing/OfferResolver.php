<?php

namespace App\Domain\Pricing;

use App\Enums\OfferType;
use App\Enums\SellingUnitType;
use App\Models\Offer;
use App\Models\Product;
use App\Models\SellingUnit;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the offer that applies to a line. Offers never combine: the one with the
 * largest saving wins, ties go to the offer that ends soonest (docs/05 §3.2).
 * Bound as a scoped singleton so live offers are loaded once per request.
 */
final class OfferResolver
{
    /** @var Collection<int, Offer>|null */
    private ?Collection $live = null;

    /** @return Collection<int, Offer> */
    public function live(): Collection
    {
        return $this->live ??= Offer::query()->live()->with('targets')->get();
    }

    public function flush(): void
    {
        $this->live = null;
    }

    /** @return Collection<int, Offer> offers matching product and unit, ignoring min quantity */
    public function candidates(Product $product, SellingUnitType $unitType): Collection
    {
        return $this->live()
            ->filter(fn (Offer $o) => $o->unit_scope->matches($unitType)
                && $o->appliesToProduct($product)
                && ($o->type !== OfferType::CartonPrice || $unitType === SellingUnitType::Carton))
            ->values();
    }

    public function best(Product $product, SellingUnit $unit, int $qty): ?Offer
    {
        $best = null;
        $bestSaving = 0;

        foreach ($this->candidates($product, $unit->type) as $offer) {
            if ($offer->min_qty !== null && $qty < $offer->min_qty) {
                continue;
            }
            $saving = OfferMath::apply($offer, $unit->price_cents, $qty, $unit->type)->savingCents();
            if ($saving <= 0) {
                continue;
            }
            if ($best === null || $saving > $bestSaving || ($saving === $bestSaving && $this->endsSooner($offer, $best))) {
                $best = $offer;
                $bestSaving = $saving;
            }
        }

        return $best;
    }

    /** The offer to advertise on a card, evaluated at the smallest quantity that unlocks it. */
    public function advertised(Product $product, SellingUnit $unit): ?Offer
    {
        $best = null;
        $bestRate = 0.0;
        foreach ($this->candidates($product, $unit->type) as $offer) {
            $qty = max($offer->min_qty ?? 1, $offer->type === OfferType::BuyXGetOne ? $offer->value + 1 : 1);
            $p = OfferMath::apply($offer, $unit->price_cents, $qty, $unit->type);
            $rate = $p->regularCents > 0 ? $p->savingCents() / $p->regularCents : 0.0;
            if ($rate > $bestRate) {
                $best = $offer;
                $bestRate = $rate;
            }
        }

        return $best;
    }

    public function price(Product $product, SellingUnit $unit, int $qty): LinePrice
    {
        return OfferMath::apply($this->best($product, $unit, $qty), $unit->price_cents, $qty, $unit->type);
    }

    private function endsSooner(Offer $a, Offer $b): bool
    {
        if ($a->ends_at === null) {
            return false;
        }

        return $b->ends_at === null || $a->ends_at->lt($b->ends_at);
    }
}
