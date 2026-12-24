<?php

namespace App\Models;

use App\Models\Concerns\OwnedThrough;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $cart_id
 * @property int|null $product_id
 * @property int|null $selling_unit_id
 * @property int $quantity
 * @property-read Product|null $product
 * @property-read SellingUnit|null $sellingUnit
 * @property-read Collection<int, CartLineItem> $items
 */
class CartLine extends Model
{
    use OwnedThrough;

    protected $guarded = [];

    /** @return array{class-string<Cart>, string} */
    protected static function owner(): array
    {
        return [Cart::class, 'cart_id'];
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<SellingUnit, $this> */
    public function sellingUnit(): BelongsTo
    {
        return $this->belongsTo(SellingUnit::class);
    }

    /** @return HasMany<CartLineItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartLineItem::class)->orderBy('id');
    }
}
