<?php

namespace App\Models;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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

    /** Active now: not paused, started, not ended. @param Builder<Offer> $query */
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

    public function statusColor(): string
    {
        return match ($this->status()) {
            'Active' => '#CDEFE3',
            'Scheduled' => '#D3E6F7',
            'Paused' => '#F6EBB5',
            default => '#E6E6E2',
        };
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

    public function badgeText(): string
    {
        return $this->badge ?: $this->autoBadge();
    }

    public function endsLabel(): string
    {
        return $this->ends_at ? 'Ends '.$this->ends_at->format('M j') : 'No end date';
    }

    /** @return list<int> */
    public function targetIds(): array
    {
        return $this->targets->pluck('target_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function appliesToProduct(Product $product): bool
    {
        $ids = $this->targetIds();

        return match ($this->target_type) {
            OfferTarget::Products => in_array($product->id, $ids, true),
            OfferTarget::Category => in_array($product->category_id, $ids, true),
            OfferTarget::Brand => in_array($product->brand_id, $ids, true),
        };
    }
}
