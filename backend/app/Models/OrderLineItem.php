<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_line_id
 * @property int|null $product_id
 * @property int|null $variant_id
 * @property string $product_name
 * @property string $variant_name
 * @property int $quantity
 */
class OrderLineItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<OrderLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
