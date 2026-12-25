<?php

namespace App\Models;

use App\Enums\SellingUnitType;
use App\Support\Words;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property SellingUnitType $type
 * @property string $label
 * @property int $base_qty
 * @property int|null $box_qty pieces in one dozen or box; null is 12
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

    /** The same as isDozen(), for single units in a query. */
    public const BY_THE_BOX = '(order_step = coalesce(box_qty, '.self::DOZEN.') or base_qty = coalesce(box_qty, '.self::DOZEN.'))';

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

    /** Pieces in one dozen or box, for units that are sold that way: 12, or the number set on the product. */
    public function box(): ?int
    {
        $box = $this->box_qty ?? self::DOZEN;

        return $this->type === SellingUnitType::Single && in_array($box, [$this->base_qty, $this->order_step], true) ? $box : null;
    }

    /** "dozen" is always 12. Any other number is named, so nobody expects 12 and gets 24. */
    public static function boxWord(int $box): string
    {
        return $box === self::DOZEN ? 'dozen' : 'box of '.$box;
    }

    /** One dozen or box is the unit: the price covers all its pieces (lip gloss, lip oil). */
    public function isWholeDozen(): bool
    {
        return $this->box() !== null && $this->base_qty === $this->box();
    }

    /** Priced per pack (or piece) but ordered a dozen or box at a time (hair beads). */
    public function stepsByDozen(): bool
    {
        return $this->box() !== null && $this->order_step === $this->box();
    }

    public function isDozen(): bool
    {
        return $this->box() !== null;
    }

    /** What counts as "one" in "buy 5, get 1 free": a dozen or box, or a single unit (docs/05 §3.3). */
    public function lot(): int
    {
        return $this->stepsByDozen() ? (int) $this->box() : 1;
    }

    /** $qty rounded up to whole steps: 10 bottles in boxes of 6 are 12. */
    public function wholeSteps(int $qty): int
    {
        $step = max(1, $this->order_step);

        return (int) ceil(max(1, $qty) / $step) * $step;
    }

    /** The least a buyer can order, and the amount the store shows prices for. */
    public function smallestOrder(): int
    {
        return $this->wholeSteps($this->min_qty);
    }

    /** How buyers order it: "dozen", "box of 24", or the unit's own word. */
    public function soldBy(?Product $product = null): string
    {
        return $this->isDozen() ? self::boxWord((int) $this->box()) : $this->word($product);
    }

    /** Short word used in buttons and after prices: pack, piece, bottle, dozen, display, carton. */
    public function word(?Product $product = null): string
    {
        return match ($this->type) {
            SellingUnitType::Display => 'display',
            SellingUnitType::Carton => 'carton',
            SellingUnitType::Single => $this->isWholeDozen() ? self::boxWord((int) $this->box()) : ($product ?? $this->product)->base_unit->value,
        };
    }

    public function words(int $n, ?Product $product = null): string
    {
        $w = $this->word($product);

        return $n === 1 ? $w : Words::plural($w);
    }
}
