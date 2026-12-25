<?php

namespace App\Models;

use App\Enums\BaseUnit;
use App\Enums\DozenMode;
use App\Enums\ProductStatus;
use App\Enums\SellingUnitType;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $brand_id
 * @property int $category_id
 * @property string $name
 * @property string $slug
 * @property string $item_number
 * @property string|null $description
 * @property BaseUnit $base_unit
 * @property ProductStatus $status
 * @property bool $ground_only
 * @property bool $ships_free
 * @property CarbonImmutable|null $new_until
 * @property int $low_stock_threshold
 * @property string|null $variant_label
 * @property array<string, string>|null $specs
 * @property array<string, string>|null $packaging
 * @property list<array{title: string, notes: string, color: string}>|null $scent_notes
 * @property CarbonImmutable|null $published_at
 * @property-read Brand $brand
 * @property-read Category $category
 * @property-read Collection<int, ProductMedia> $media
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Collection<int, SellingUnit> $sellingUnits
 */
class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_unit' => BaseUnit::class,
            'status' => ProductStatus::class,
            'ground_only' => 'boolean',
            'ships_free' => 'boolean',
            'new_until' => 'date',
            'specs' => 'array',
            'packaging' => 'array',
            'scent_notes' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(ProductMedia::class)->orderBy('sort');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    /** @return HasMany<SellingUnit, $this> */
    public function sellingUnits(): HasMany
    {
        return $this->hasMany(SellingUnit::class)->orderBy('sort');
    }

    /** @param Builder<Product> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /**
     * Products that at least one of these offers is for: one query, however many offers there are.
     *
     * @param  Builder<Product>  $query
     * @param  iterable<Offer>  $offers
     */
    public function scopeInOffers(Builder $query, iterable $offers): void
    {
        $ids = ['id' => [], 'category_id' => [], 'brand_id' => []];
        foreach ($offers as $offer) {
            array_push($ids[$offer->target_type->productColumn()], ...$offer->targetIds());
        }
        $query->where(function (Builder $w) use ($ids) {
            foreach ($ids as $column => $values) {
                $w->orWhereIn('products.'.$column, array_unique($values));
            }
        });
    }

    /**
     * Products with a color under its warning level: the same rule as ProductVariant::isLow(), in SQL so it can be paged.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        // Added instead of subtracted: MySQL refuses a negative result between unsigned columns.
        $colors = '(select count(*) from product_variants as n where n.product_id = products.id and n.is_active = 1)';
        $query->where('low_stock_threshold', '>', 0)
            ->whereHas('variants', fn ($v) => $v->where('is_active', true)
                ->whereRaw("stock_on_hand * $colors < products.low_stock_threshold + stock_reserved * $colors"));
    }

    public function coverPath(): ?string
    {
        return $this->media->first()?->path;
    }

    public function coverUrl(): ?string
    {
        $path = $this->coverPath();

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function isNew(): bool
    {
        return $this->new_until !== null && $this->new_until->gte(now()->startOfDay());
    }

    /** @return Collection<int, ProductVariant> */
    public function activeVariants(): Collection
    {
        return $this->variants->where('is_active', true)->values();
    }

    public function hasColors(): bool
    {
        return $this->activeVariants()->whereNotNull('hex')->isNotEmpty();
    }

    public function unit(SellingUnitType $type): ?SellingUnit
    {
        return $this->sellingUnits->first(fn (SellingUnit $u) => $u->type === $type && $u->is_enabled);
    }

    /** @return Collection<int, SellingUnit> */
    public function enabledUnits(): Collection
    {
        return $this->sellingUnits->where('is_enabled', true)->values();
    }

    /** What one unit of stock is: a dozen or box in categories sold that way, else one piece, pack or bottle (docs/05 §4). */
    public function stockLot(): int
    {
        if ($this->category->dozen_mode === DozenMode::Off) {
            return 1;
        }

        return $this->sellingUnits->first(fn (SellingUnit $u) => $u->type === SellingUnitType::Single)?->box() ?? SellingUnit::DOZEN;
    }

    /** Pieces as stock: 2880 → "240 dozen", "120 boxes of 24" or "2,880 bottles". Pass each color on its own: only full boxes count. */
    public function stockText(int ...$pieces): string
    {
        $lot = $this->stockLot();
        $n = array_sum(array_map(fn (int $q) => intdiv($q, $lot), $pieces));
        $word = $lot > 1 ? SellingUnit::boxWord($lot) : $this->base_unit->value;

        return number_format($n).' '.($n === 1 ? $word : Words::plural($word));
    }

    /** Stock buyers can take, in stock units (full boxes of each color). */
    public function availableStock(): int
    {
        return (int) $this->activeVariants()->sum(fn (ProductVariant $v) => intdiv($v->available(), $this->stockLot()));
    }

    public function spec(string $key): ?string
    {
        $value = ($this->specs ?? [])[$key] ?? null;

        return $value === null ? null : (string) $value;
    }
}
