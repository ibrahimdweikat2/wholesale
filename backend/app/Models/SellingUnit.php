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
    public const DOZEN = 12;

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

    /** One dozen is the unit: the price covers its 12 pieces (lip gloss, lip oil). */
    public function isWholeDozen(): bool
    {
        return $this->type === SellingUnitType::Single && $this->base_qty === self::DOZEN;
    }

    /** Priced per pack (or piece) but ordered 12 at a time (hair beads). */
    public function stepsByDozen(): bool
    {
        return $this->type === SellingUnitType::Single && $this->order_step === self::DOZEN;
    }

    public function isDozen(): bool
    {
        return $this->isWholeDozen() || $this->stepsByDozen();
    }

    /** What counts as "one" in "buy 5, get 1 free": a dozen, or a single unit (docs/05 §3.3). */
    public function lot(): int
    {
        return $this->stepsByDozen() ? self::DOZEN : 1;
    }

    /** How buyers order it: "dozen", or the unit's own word. */
    public function soldBy(?Product $product = null): string
    {
        return $this->isDozen() ? 'dozen' : $this->word($product);
    }

    /** Short word used in buttons and after prices: pack, piece, bottle, dozen, display, carton. */
    public function word(?Product $product = null): string
    {
        return match ($this->type) {
            SellingUnitType::Display => 'display',
            SellingUnitType::Carton => 'carton',
            SellingUnitType::Single => $this->isWholeDozen() ? 'dozen' : ($product ?? $this->product)->base_unit->value,
        };
    }

    public function words(int $n, ?Product $product = null): string
    {
        $w = $this->word($product);

        return $n === 1 || $w === 'dozen' ? $w : $w.'s';
    }
}
