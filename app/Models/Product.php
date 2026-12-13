<?php

namespace App\Models;

use App\Enums\BaseUnit;
use App\Enums\ProductStatus;
use App\Enums\SellingUnitType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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
 * @property bool $fits_mixed_carton
 * @property bool $ground_only
 * @property Carbon|null $new_until
 * @property int $low_stock_threshold
 * @property string|null $variant_label
 * @property array<string, string>|null $specs
 * @property array<string, string>|null $packaging
 * @property list<array{title: string, notes: string, color: string}>|null $scent_notes
 * @property Carbon|null $published_at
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
            'fits_mixed_carton' => 'boolean',
            'ground_only' => 'boolean',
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

    /** Price per base unit inside a mixed carton: the carton tier, else display, else single. */
    public function mixedPiecePriceCents(): int
    {
        foreach ([SellingUnitType::Carton, SellingUnitType::Display, SellingUnitType::Single] as $type) {
            $u = $this->unit($type);
            if ($u && $u->base_qty > 0 && $u->price_cents > 0) {
                return (int) round($u->price_cents / $u->base_qty);
            }
        }

        return 0;
    }

    public function availableStock(): int
    {
        return (int) $this->activeVariants()->sum(fn (ProductVariant $v) => $v->available());
    }

    public function spec(string $key): ?string
    {
        $value = ($this->specs ?? [])[$key] ?? null;

        return $value === null ? null : (string) $value;
    }
}
