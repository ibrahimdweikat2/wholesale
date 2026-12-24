<?php

namespace App\Http\Presenters;

use App\Domain\Pricing\OfferMath;
use App\Domain\Pricing\OfferResolver;
use App\Enums\SellingUnitType;
use App\Models\BestSellerRanking;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use App\Support\BusinessCalendar;
use App\Support\Settings;

/**
 * Builds product data for the API. Price fields are ONLY added when $priced is true
 * (approved buyers and staff) so guests never receive wholesale prices (docs/03 §5).
 */
final class ProductPresenter
{
    /** @var array<int, bool>|null */
    private static ?array $bestSellerIds = null;

    public function __construct(private readonly OfferResolver $offers) {}

    /** @return array<string, mixed> */
    public function card(Product $product, bool $priced): array
    {
        $units = $product->enabledUnits();
        $default = $this->defaultUnit($product);
        $deal = $default ? $this->offers->advertised($product, $default) : null;
        $variants = $product->activeVariants();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'brand' => $product->brand->name,
            'itemNumber' => $product->item_number,
            'image' => $product->coverUrl(),
            'category' => $product->category->name,
            'categorySlug' => $product->category->slug,
            'badge' => $this->badge($product),
            'deal' => $deal?->badgeText($default),
            'packText' => $this->packText($product),
            // What is counted inside a dozen, box or carton: pieces, packs, bottles.
            'pieces' => $product->base_unit->plural(2),
            'variantsText' => $product->variant_label ?: ($product->hasColors() ? $variants->count().' colors' : null),
            'hasColors' => $product->hasColors(),
            'inStock' => $product->availableStock() > 0,
            'groundOnly' => $product->ground_only,
            'defaultUnitId' => $default?->id,
            'defaultVariantId' => $variants->sortByDesc(fn (ProductVariant $v) => $v->available())->first()?->id,
            'units' => $units->map(fn (SellingUnit $u) => $this->unit($product, $u, $priced))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function unit(Product $product, SellingUnit $unit, bool $priced): array
    {
        $data = [
            'id' => $unit->id,
            'type' => $unit->type->value,
            'label' => $unit->label,
            'word' => $unit->word($product),
            'wordPlural' => $unit->words(2, $product),
            'soldBy' => $unit->soldBy($product),
            'baseQty' => $unit->base_qty,
            'step' => max(1, $unit->order_step),
            'min' => max(1, $unit->min_qty),
            'onePerVariant' => $unit->one_variant_per_unit,
            'sub' => $this->unitSub($product, $unit),
        ];

        if (! $priced) {
            return $data;
        }

        $offer = $this->offers->advertised($product, $unit);
        $applied = OfferMath::apply($offer, $unit->price_cents, $offer ? OfferMath::unlockQty($offer, $unit->lot()) : 1, $unit->type, $unit->lot());

        return $data + [
            'price' => $unit->price_cents,
            'effective' => $applied->effectiveUnitCents,
            'was' => $offer ? $unit->price_cents : null,
            'offer' => $offer ? ['id' => $offer->id, 'type' => $offer->type->value, 'value' => $offer->value, 'badge' => $offer->badgeText($unit), 'minQty' => $offer->min_qty] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Product $product, bool $priced): array
    {
        $variants = $product->activeVariants();
        $count = max(1, $variants->count());
        $default = $this->defaultUnit($product);
        $offer = $default ? $this->offers->advertised($product, $default) : null;

        return $this->card($product, $priced) + [
            'description' => $product->description,
            'gallery' => $product->media->map(fn ($m) => ['src' => $m->url(), 'alt' => $m->alt ?: $product->name])->values()->all(),
            'baseUnit' => $product->base_unit->value,
            'variants' => $variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'hex' => $v->hex,
                // The exact number would show everybody how much of it we sell.
                'available' => $priced ? $v->available() : null,
                'stock' => $v->available() < $product->stockLot() ? 'Out of stock' : ($v->isLow($product->low_stock_threshold, $count) ? 'Low stock' : 'In stock'),
            ])->values()->all(),
            'offerLink' => $offer ? $offer->badgeText($default).($offer->ends_at ? ' until '.BusinessCalendar::local($offer->ends_at)->format('F j') : '') : null,
            'specs' => $this->facts($product->specs ?? []),
            'packaging' => $this->facts($product->packaging ?? []),
            'shipping' => $this->shippingFacts($product),
            'scentNotes' => $product->scent_notes ?? [],
            'isPerfume' => $product->base_unit->value === 'bottle',
        ];
    }

    private function defaultUnit(Product $product): ?SellingUnit
    {
        $units = $product->enabledUnits();

        return $product->base_unit->value === 'piece'
            ? ($product->unit(SellingUnitType::Display) ?? $units->first())
            : $units->first();
    }

    /** @return array{text: string}|null */
    private function badge(Product $product): ?array
    {
        self::$bestSellerIds ??= BestSellerRanking::query()
            ->where('period', BestSellerRanking::max('period'))
            ->pluck('product_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        if ($product->isNew()) {
            return ['text' => 'New'];
        }
        if (isset(self::$bestSellerIds[$product->id])) {
            return ['text' => 'Best seller'];
        }

        return null;
    }

    public static function forgetBestSellers(): void
    {
        self::$bestSellerIds = null;
    }

    private function packText(Product $product): string
    {
        $display = $product->unit(SellingUnitType::Display);
        $carton = $product->unit(SellingUnitType::Carton);
        if ($display) {
            return $display->label.($carton ? ' · '.strtolower($carton->label) : '');
        }
        $about = $product->variant_label ?: ($product->hasColors() ? $product->activeVariants()->count().' colors' : ucfirst($product->base_unit->value));

        return ($product->unit(SellingUnitType::Single)?->isDozen() ? 'By the dozen · ' : '').$about;
    }

    private function unitSub(Product $product, SellingUnit $unit): string
    {
        return match ($unit->type) {
            SellingUnitType::Single => match (true) {
                $unit->isDozen() => SellingUnit::DOZEN.' '.$product->base_unit->plural(SellingUnit::DOZEN).($product->hasColors() ? ' of one color' : ($unit->isWholeDozen() ? ', one price' : ' at a time')),
                $product->hasColors() => 'One color per '.$unit->word($product),
                default => 'Single '.$unit->word($product),
            },
            SellingUnitType::Display => $unit->base_qty.' pieces per display',
            SellingUnitType::Carton => $unit->base_qty.' '.$product->base_unit->plural($unit->base_qty).' per carton'.($unit->one_variant_per_unit && $product->hasColors() ? ' · one color' : ''),
        };
    }

    /**
     * @param  array<string, mixed>  $map
     * @return list<array{k: string, v: string}>
     */
    private function facts(array $map): array
    {
        $out = [];
        foreach ($map as $k => $v) {
            // Text like "[UPC]" is a gap in the sample data, not something to tell a buyer.
            if ($v === null || $v === '' || str_contains((string) $v, '[')) {
                continue;
            }
            $out[] = ['k' => ucfirst(str_replace('_', ' ', (string) $k)), 'v' => (string) $v];
        }

        return $out;
    }

    /** @return list<array{k: string, v: string}> */
    private function shippingFacts(Product $product): array
    {
        return [
            ['k' => 'Leaves our warehouse in', 'v' => (string) Settings::get('order_rules.handling_text')],
            ['k' => 'Damaged or missing items', 'v' => $product->ground_only ? 'Tell us within 14 days. Perfume goes back only in its sealed box' : 'Tell us within 14 days and we replace them'],
        ];
    }

    /** The unit an offer is shown on, or null when none of the product's units can use it. */
    private function offerUnit(Product $product, Offer $offer): ?SellingUnit
    {
        return $offer->type->value === 'carton_price'
            ? $product->unit(SellingUnitType::Carton)
            : ($offer->unit_scope->value === 'any' ? $this->defaultUnit($product) : $product->unit(SellingUnitType::from($offer->unit_scope->value)));
    }

    /**
     * What buyers pay with an offer for the amount they order at a time (a dozen, a bottle, a carton).
     * Only for people who may see prices.
     *
     * @return array{now: int, was: int, word: string}|null
     */
    public function offerPrice(Product $product, Offer $offer): ?array
    {
        $unit = $this->offerUnit($product, $offer);
        if ($unit === null) {
            return null;
        }
        $applied = OfferMath::apply($offer, $unit->price_cents, OfferMath::unlockQty($offer, $unit->lot()), $unit->type, $unit->lot());

        return ['now' => $applied->effectiveUnitCents * $unit->lot(), 'was' => $unit->price_cents * $unit->lot(), 'word' => $unit->soldBy($product)];
    }

    /** @return array<string, mixed> Card for the Sales page, one per live offer × product. */
    public function saleCard(Product $product, Offer $offer, bool $priced): array
    {
        $unit = $this->offerUnit($product, $offer);

        if ($unit === null) {
            return [];
        }

        $card = $this->card($product, $priced);
        $kind = $offer->type->salesKind();
        $data = $card + [
            'key' => $offer->id.'-'.$product->id,
            'kind' => $kind,
            'saleBadge' => $offer->badgeText($unit),
            'ends' => $offer->endsLabel(),
            'saleUnit' => $this->unit($product, $unit, false),
            'salePack' => $kind === 'carton' ? $unit->label.' · '.$unit->base_qty.' '.$product->base_unit->plural($unit->base_qty) : ($kind === 'bxgy' ? ($unit->isDozen() ? '' : $unit->label.' · ').($offer->value + 1).($unit->isDozen() ? ' dozen' : '').' for the price of '.$offer->value : $card['packText']),
        ];

        if ($priced) {
            $applied = OfferMath::apply($offer, $unit->price_cents, OfferMath::unlockQty($offer, $unit->lot()), $unit->type, $unit->lot());
            $data['salePrice'] = ['now' => $applied->effectiveUnitCents, 'was' => $unit->price_cents];
        }

        return $data;
    }
}
