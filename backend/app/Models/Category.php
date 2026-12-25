<?php

namespace App\Models;

use App\Enums\DozenMode;
use App\Enums\TileColor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property TileColor $tile_color
 * @property string|null $cover_path
 * @property string|null $summary
 * @property bool $show_on_home
 * @property DozenMode $dozen_mode
 * @property bool $is_active
 */
class Category extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tile_color' => TileColor::class,
            'show_on_home' => 'boolean',
            'dozen_mode' => DozenMode::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * The categories of the store, in the order of the menu. products_count has the products of the groups inside, too. A
     * category without any is left out: its page would be empty.
     *
     * @return Collection<int, Category>
     */
    public static function selling(): Collection
    {
        $inside = self::query()->whereNotNull('parent_id')->pluck('parent_id', 'id');
        $counts = Product::active()->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

        return self::query()->where('is_active', true)->whereNull('parent_id')->orderBy('sort')->orderBy('name')->get()
            ->each(fn (self $c) => $c->setAttribute('products_count', (int) $counts->only([$c->id, ...$inside->filter(fn ($p) => (int) $p === $c->id)->keys()])->sum()))
            ->filter(fn (self $c) => $c->getAttribute('products_count') > 0)->values();
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }
}
