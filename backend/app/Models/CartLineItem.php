<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $cart_line_id
 * @property int $product_id
 * @property int $variant_id
 * @property int $quantity
 * @property-read Product $product
 * @property-read ProductVariant $variant
 */
class CartLineItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<CartLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(CartLine::class, 'cart_line_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
