<?php

namespace App\Domain\Pricing;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;

/** Mixed carton rules and pricing (docs/05 §4). Quantities are base units (pieces or packs). */
final class MixedCarton
{
    /** @return array{size: int, max: int, per: int, cross: bool, mode: string, fixed: int, discount: int} */
    public static function rules(): array
    {
        $r = Settings::group('mixed_carton');
        $size = (int) $r['size'];
        $max = max(1, (int) $r['max_products']);

        return [
            'size' => $size,
            'max' => $max,
            'per' => intdiv($size, $max),
            'cross' => (bool) $r['cross_category'],
            'mode' => (string) $r['pricing_mode'],
            'fixed' => (int) $r['fixed_price_cents'],
            'discount' => (int) $r['extra_discount_bp'],
        ];
    }

    public static function isEligible(Product $product): bool
    {
        return $product->status === ProductStatus::Active
            && $product->fits_mixed_carton
            && ! $product->ground_only
            && $product->category->mix_allowed;
    }

    /** @return Collection<int, Product> */
    public static function eligibleProducts(): Collection
    {
        return Product::query()->active()
            ->where('fits_mixed_carton', true)
            ->where('ground_only', false)
            ->whereHas('category', fn ($q) => $q->where('mix_allowed', true))
            ->with(['category', 'media', 'variants', 'sellingUnits', 'brand'])
            ->orderBy('category_id')->orderBy('name')
            ->get();
    }

    /**
     * Validate one carton. $parts maps product id => base units in the carton.
     *
     * @param  array<int, int>  $parts
     * @param  array<int, Product>  $products  keyed by id
     */
    public static function validate(array $parts, array $products): ?string
    {
        $r = self::rules();
        $parts = array_filter($parts, fn ($q) => $q > 0);

        if (count($parts) === 0) {
            return 'Add products to the carton first.';
        }
        if (count($parts) > $r['max']) {
            return 'A mixed carton holds up to '.$r['max'].' products.';
        }

        $categories = [];
        foreach ($parts as $productId => $qty) {
            $product = $products[$productId] ?? null;
            if ($product === null || ! self::isEligible($product)) {
                return ($product->name ?? 'This product').' cannot go in a mixed carton.';
            }
            if ($qty % $r['per'] !== 0) {
                return 'Each product fills blocks of '.$r['per'].' pieces.';
            }
            $categories[$product->category_id] = true;
        }

        if (! $r['cross'] && count($categories) > 1) {
            return 'Every product in a carton must come from the same category.';
        }

        $total = array_sum($parts);
        if ($total !== $r['size']) {
            return 'The carton holds '.$total.' of '.$r['size'].' pieces. Add '.($r['size'] - $total).' more to fill it.';
        }

        return null;
    }

    /**
     * Price of one carton in cents.
     *
     * @param  array<int, int>  $parts  product id => base units
     * @param  array<int, Product>  $products
     */
    public static function price(array $parts, array $products): int
    {
        $r = self::rules();
        if ($r['mode'] === 'fixed') {
            $price = $r['fixed'];
        } else {
            $price = 0;
            foreach ($parts as $productId => $qty) {
                $price += $qty * $products[$productId]->mixedPiecePriceCents();
            }
        }

        return (int) round($price * (10000 - $r['discount']) / 10000);
    }
}
