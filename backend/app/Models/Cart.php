<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $company_id
 * @property-read Collection<int, CartLine> $lines
 * @property-read Company $company
 */
class Cart extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<CartLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CartLine::class)->orderBy('id');
    }

    /** Eager-load everything the pricing engine and the cart page need. */
    public function loadForPricing(): self
    {
        return $this->load([
            'lines.product.brand',
            'lines.product.category',
            'lines.product.media',
            'lines.product.sellingUnits',
            'lines.product.variants',
            'lines.sellingUnit',
            'lines.items.product.media',
            'lines.items.product.sellingUnits',
            'lines.items.product.brand',
            'lines.items.variant',
        ]);
    }
}
