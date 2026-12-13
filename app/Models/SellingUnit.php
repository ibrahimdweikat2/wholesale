<?php

namespace App\Models;

use App\Enums\SellingUnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property SellingUnitType $type
 * @property string $label
 * @property int $base_qty
 * @property int $price_cents
 * @property int $order_step
 * @property int $min_qty
 * @property bool $one_variant_per_unit
 * @property bool $is_enabled
 * @property int $sort
 * @property-read Product $product
 */
class SellingUnit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => SellingUnitType::class,
            'one_variant_per_unit' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Short word used in buttons: pack, piece, bottle, display, carton. */
    public function word(?Product $product = null): string
    {
        return match ($this->type) {
            SellingUnitType::Display => 'display',
            SellingUnitType::Carton => 'carton',
            SellingUnitType::Single => ($product ?? $this->product)->base_unit->value,
        };
    }

    public function words(int $n, ?Product $product = null): string
    {
        $w = $this->word($product);

        return $n === 1 ? $w : $w.'s';
    }
}
