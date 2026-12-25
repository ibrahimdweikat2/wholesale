<?php

namespace App\Models;

use App\Enums\OrderLineKind;
use App\Support\Words;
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
 * @property int|null $lot_qty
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

    /**
     * Hair beads are priced per pack and ordered a dozen or a box at a time, so buyers count them that way. The number is
     * saved with the order; older orders were always by 12.
     */
    public function lot(): int
    {
        if ($this->lot_qty !== null) {
            return max(1, $this->lot_qty);
        }

        return $this->unit_label === 'Pack' && $this->quantity % SellingUnit::DOZEN === 0
            && $this->items->every(fn (OrderLineItem $i) => $i->quantity % SellingUnit::DOZEN === 0) ? SellingUnit::DOZEN : 1;
    }

    /** One of what was ordered: dozen, box of 24, bottle, carton. */
    public function word(): string
    {
        return $this->lot() > 1 ? SellingUnit::boxWord($this->lot()) : match ($this->unit_type) {
            'display', 'carton' => $this->unit_type,
            // Older orders have the offer in the name of the unit: "Dozen · 1 free".
            default => mb_strtolower(trim(explode('·', $this->unit_label)[0])),
        };
    }

    /** "6 dozen", "3 bottles". */
    public function amount(): string
    {
        return Words::count(intdiv($this->quantity, $this->lot()), $this->word());
    }

    /** What one of them costs before offers like "buy 5, get 1 free". */
    public function eachCents(): int
    {
        return $this->unit_price_cents * $this->lot();
    }

    /** "Pink 2, Black 2, Lime 1", or null for products without colors. */
    public function colors(): ?string
    {
        $items = $this->kind === OrderLineKind::Single ? $this->items : collect();
        if ($items->count() < 2 && ! str_contains((string) $this->detail, (string) ($items->first()->variant_name ?? '-').' ')) {
            return null;
        }

        return $items->map(fn (OrderLineItem $i) => $i->variant_name.' '.intdiv($i->quantity, $this->lot()))->implode(', ');
    }
}
