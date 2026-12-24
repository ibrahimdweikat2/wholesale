<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_path
 * @property string|null $website
 * @property string|null $origin_country
 * @property string|null $about
 * @property bool $show_in_strip
 */
class Brand extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['show_in_strip' => 'boolean'];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Every brand with something to buy, from A to Z. Its products come with it, best sellers first.
     *
     * @return Collection<int, self>
     */
    public static function selling(): Collection
    {
        return self::query()->whereHas('products', fn ($q) => $q->active())
            ->with(['products' => fn ($q) => $q->active()->with(['media', 'category'])
                ->orderByRaw('CASE WHEN best_seller_sort IS NULL THEN 1 ELSE 0 END')->orderBy('best_seller_sort')->orderBy('id')])
            ->get()->sortBy(fn (self $b) => mb_strtolower($b->name))->values();
    }

    /**
     * How a store sees the brand: its logo, or the photo of a product until there is one.
     *
     * @return array{id: int, name: string, image: string|null, isLogo: bool}
     */
    public function tile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'image' => $this->logoUrl() ?? $this->products->map(fn (Product $p) => $p->coverUrl())->filter()->first(),
            'isLogo' => $this->logo_path !== null,
        ];
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
