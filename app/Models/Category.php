<?php

namespace App\Models;

use App\Enums\TileColor;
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
 * @property bool $mix_allowed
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
            'mix_allowed' => 'boolean',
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

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }
}
