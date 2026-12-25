<?php

namespace App\Models;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Support\BusinessCalendar;
use App\Support\Words;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $name
 * @property string|null $badge
 * @property OfferType $type
 * @property int $value
 * @property int|null $min_qty
 * @property OfferTarget $target_type
 * @property OfferUnitScope $unit_scope
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $show_on_sales
 * @property bool $mention_in_top_bar
 * @property Carbon|null $paused_at
 */
class Offer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => OfferType::class,
            'target_type' => OfferTarget::class,
            'unit_scope' => OfferUnitScope::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'paused_at' => 'datetime',
            'show_on_sales' => 'boolean',
            'mention_in_top_bar' => 'boolean',
        ];
    }

    /** @return HasMany<OfferTargetRow, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(OfferTargetRow::class);
    }

    /**
     * Active now: not paused, started, not ended.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $now = now();
        $query->whereNull('paused_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    public function status(): string
    {
        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return 'Ended';
        }
        if ($this->paused_at !== null) {
            return 'Paused';
        }
        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return 'Scheduled';
        }

        return 'Active';
    }

    public function isLive(): bool
    {
        return $this->status() === 'Active';
    }

    public function autoBadge(): string
    {
        $trim = fn (float $n) => rtrim(rtrim(number_format($n, 2), '0'), '.');

        return match ($this->type) {
            OfferType::Percent => $trim($this->value / 100).'% off',
            OfferType::Amount => '$'.$trim($this->value / 100).' off',
            OfferType::BuyXGetOne => 'Buy '.$this->value.', get 1 free',
            OfferType::CartonPrice => 'Carton deal',
        };
    }

    /** Pass the unit it is shown on: "Buy 5 dozen, get 1 free", "Buy 5 boxes of 24, get 1 free". */
    public function badgeText(?SellingUnit $unit = null): string
    {
        if (! $this->badge && $this->type === OfferType::BuyXGetOne && $unit?->isDozen()) {
            return 'Buy '.Words::count($this->value, $unit->soldBy()).', get 1 free';
        }

        return $this->badge ?: $this->autoBadge();
    }

    public function endsLabel(): string
    {
        return $this->ends_at ? 'Ends '.$this->endsOn() : 'No end date';
    }

    /** The first day of the offer at the store, for example "Dec 1". */
    public function startsOn(): ?string
    {
        return $this->starts_at ? BusinessCalendar::local($this->starts_at)->format('M j') : null;
    }

    /** The last day of the offer at the store, for example "Dec 31". */
    public function endsOn(): ?string
    {
        return $this->ends_at ? BusinessCalendar::local($this->ends_at)->format('M j') : null;
    }

    /** @return list<int> */
    public function targetIds(): array
    {
        return array_values($this->targets->map(fn (OfferTargetRow $t) => (int) $t->target_id)->all());
    }

    public function appliesToProduct(Product $product): bool
    {
        return in_array($product->getAttribute($this->target_type->productColumn()), $this->targetIds(), true);
    }

    /**
     * The products of this offer, out of products that are already loaded.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public function among(Collection $products): Collection
    {
        $column = $this->target_type->productColumn();
        $ids = array_flip($this->targetIds());

        return $products->filter(fn (Product $p) => isset($ids[$p->getAttribute($column)]))->values()->toBase();
    }
}
