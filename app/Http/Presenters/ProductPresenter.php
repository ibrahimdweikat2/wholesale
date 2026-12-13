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
use App\Support\Money;
use App\Support\Settings;

/**
 * Builds product props for Inertia. Price fields are ONLY added when $priced is true
 * (approved buyers and staff) so guests never receive wholesale prices (docs/03 §5).
 */
final class ProductPresenter
{
    /** @var array<int, true>|null */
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
            'deal' => $deal?->badgeText(),
            'packText' => $this->packText($product),
            'variantsText' => $product->variant_label ?: ($product->hasColors() ? $variants->count().' colors' : null),
            'inStock' => $product->availableStock() > 0,
            'fitsMixed' => $product->fits_mixed_carton && $product->category->mix_allowed,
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
        $applied = OfferMath::apply($offer, $unit->price_cents, $offer && $offer->type->value === 'buy_x_get_one' ? $offer->value + 1 : max(1, $offer?->min_qty ?? 1), $unit->type);

        return $data + [
            'price' => $unit->price_cents,
            'effective' => $applied->effectiveUnitCents,
            'was' => $offer ? $unit->price_cents : null,
            'offer' => $offer ? ['id' => $offer->id, 'type' => $offer->type->value, 'value' => $offer->value, 'badge' => $offer->badgeText(), 'minQty' => $offer->min_qty] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Product $product, bool $priced): array
    {
        $variants = $product->activeVariants();
        $count = max(1, $variants->count());
        $rules = Settings::group('order_rules');
        $default = $this->defaultUnit($product);
        $offer = $default ? $this->offers->advertised($product, $default) : null;

        $chips = ['Ships in '.$rules['handling_text'], 'Minimum order '.Money::format((int) $rules['minimum_cents']), 'Free shipping over '.Money::format((int) $rules['free_shipping_cents'])];
        if ($product->ground_only) {
            $chips = ['Ground shipping only', $product->fits_mixed_carton ? 'Fits a mixed carton' : 'Not part of mixed cartons', 'Minimum order '.Money::format((int) $rules['minimum_cents'])];
        }

        return $this->card($product, $priced) + [
            'description' => $product->description,
            'gallery' => $product->media->map(fn ($m) => ['src' => $m->url(), 'alt' => $m->alt ?: $product->name])->values()->all(),
            'hasColors' => $product->hasColors(),
            'baseUnit' => $product->base_unit->value,
            'variants' => $variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'hex' => $v->hex,
                'available' => $v->available(),
                'stock' => $v->available() <= 0 ? 'Out of stock' : ($v->isLow($product->low_stock_threshold, $count) ? 'Low stock' : 'In stock'),
            ])->values()->all(),
            'chips' => $chips,
            'offerLink' => $offer ? $offer->badgeText().($offer->ends_at ? ' until '.$offer->ends_at->format('M j') : '') : null,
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

    private function badge(Product $product): ?array
    {
        self::$bestSellerIds ??= BestSellerRanking::query()
            ->where('period', BestSellerRanking::max('period'))
            ->pluck('product_id')->flip()->map(fn () => true)->all();

        if ($product->isNew()) {
            return ['text' => 'New', 'color' => '#FCDCC5'];
        }
        if (isset(self::$bestSellerIds[$product->id])) {
            return ['text' => 'Best seller', 'color' => '#F6EBB5'];
        }
        if ($product->fits_mixed_carton && $product->category->mix_allowed) {
            return ['text' => 'Mix OK', 'color' => '#CDEFE3'];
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
        $parts = [];
        if ($display) {
            $parts[] = $display->label;
        }
        if ($carton && $display) {
            $parts[] = strtolower($carton->label);
        }
        if (! $display) {
            $parts[] = $product->variant_label ?: ($product->hasColors() ? $product->activeVariants()->count().' colors' : ucfirst($product->base_unit->value));
        }

        return implode(' · ', $parts);
    }

    private function unitSub(Product $product, SellingUnit $unit): string
    {
        return match ($unit->type) {
            SellingUnitType::Single => $product->hasColors() ? 'One color per '.$unit->word($product) : 'Single '.$unit->word($product),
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
            if ($v === null || $v === '') {
                continue;
            }
            $out[] = ['k' => ucfirst(str_replace('_', ' ', (string) $k)), 'v' => (string) $v];
        }

        return $out;
    }

    /** @return list<array{k: string, v: string}> */
    private function shippingFacts(Product $product): array
    {
        $rules = Settings::group('order_rules');

        return [
            ['k' => 'Ships from', 'v' => (string) Settings::get('store.warehouse_location')],
            ['k' => 'Handling', 'v' => (string) $rules['handling_text']],
            ['k' => $product->ground_only ? 'Ships by' : 'Free shipping', 'v' => $product->ground_only ? 'Ground only. Perfume is a flammable liquid' : 'On orders over '.Money::format((int) $rules['free_shipping_cents'])],
            ['k' => 'Returns', 'v' => $product->ground_only ? 'Sealed boxes only' : 'Damaged items replaced within 14 days'],
        ];
    }

    /** @return array<string, mixed> Card for the Sales page, one per live offer × product. */
    public function saleCard(Product $product, Offer $offer, bool $priced): array
    {
        $unit = $offer->type->value === 'carton_price'
            ? $product->unit(SellingUnitType::Carton)
            : ($offer->unit_scope->value === 'any' ? $this->defaultUnit($product) : $product->unit(SellingUnitType::from($offer->unit_scope->value)));

        if ($unit === null) {
            return [];
        }

        $card = $this->card($product, $priced);
        $kind = $offer->type->salesKind();
        $data = $card + [
            'key' => $offer->id.'-'.$product->id,
            'kind' => $kind,
            'saleBadge' => $offer->badgeText(),
            'ends' => $offer->endsLabel(),
            'saleUnit' => $this->unit($product, $unit, false),
            'salePack' => $kind === 'carton' ? $unit->label.' · '.$unit->base_qty.' '.$product->base_unit->plural($unit->base_qty) : ($kind === 'bxgy' ? $unit->label.' · '.($offer->value + 1).' for the price of '.$offer->value : $card['packText']),
        ];

        if ($priced) {
            $qty = $offer->type->value === 'buy_x_get_one' ? $offer->value + 1 : max(1, $offer->min_qty ?? 1);
            $applied = OfferMath::apply($offer, $unit->price_cents, $qty, $unit->type);
            $data['salePrice'] = ['now' => $applied->effectiveUnitCents, 'was' => $unit->price_cents];
        }

        return $data;
    }
}
