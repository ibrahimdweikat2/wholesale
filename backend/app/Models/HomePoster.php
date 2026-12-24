<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An offer poster on the home page. It shows only while its offer runs (App\Services\HomeContent).
 *
 * @property int $id
 * @property int $offer_id
 * @property string $kind ready: words and product photos · own: a picture the admin designed
 * @property string $look purple, pink or gold
 * @property string|null $big
 * @property string|null $name
 * @property string|null $line Null: written from the offer, with the price for people who may see it
 * @property string|null $button
 * @property string|null $image_path
 * @property string|null $image_phone_path
 * @property string|null $alt
 * @property bool $is_on
 * @property int $sort
 * @property-read Offer $offer
 */
class HomePoster extends Model
{
    public const LOOKS = ['purple', 'pink', 'gold'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_on' => 'boolean'];
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function phoneImageUrl(): ?string
    {
        return $this->image_phone_path ? Storage::disk('public')->url($this->image_phone_path) : null;
    }
}
