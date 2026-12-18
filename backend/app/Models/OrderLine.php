<?php

namespace App\Models;

use App\Enums\OrderLineKind;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $order_id
 * @property OrderLineKind $kind
 * @property int|null $product_id
 * @property string $product_name
 * @property string|null $brand_name
 * @property string|null $item_number
 * @property string|null $image_path
 * @property string|null $unit_type
 * @property string $unit_label
 * @property string|null $detail
 * @property int $quantity
 * @property int $base_qty_per_unit
 * @property int $unit_price_cents
 * @property int $free_units
 * @property int $line_regular_cents
 * @property int $line_total_cents
 * @property int|null $offer_id
 * @property string|null $offer_label
 * @property-read Collection<int, OrderLineItem> $items
 */
class OrderLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => OrderLineKind::class];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<OrderLineItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderLineItem::class)->orderBy('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
