<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property string $name
 * @property string|null $hex
 * @property int $stock_on_hand
 * @property int $stock_reserved
 * @property bool $is_active
 * @property int $sort
 * @property-read Product $product
 */
class ProductVariant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function available(): int
    {
        return max(0, $this->stock_on_hand - $this->stock_reserved);
    }

    /** Low stock when available is under the product threshold split across its variants. */
    public function isLow(int $threshold, int $variantCount): bool
    {
        if ($threshold <= 0) {
            return false;
        }

        return $this->available() < (int) ceil($threshold / max(1, $variantCount));
    }
}
