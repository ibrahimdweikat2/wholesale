<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A wide picture at the top of the home page. Pressing it opens its category (App\Services\HomeContent).
 *
 * @property int $id
 * @property int $category_id
 * @property string $image_path
 * @property string $image_phone_path
 * @property string $alt What the picture says, for people who cannot see it
 * @property bool $is_on
 * @property int $sort
 * @property-read Category $category
 */
class HomePicture extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_on' => 'boolean'];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function imageUrl(): string
    {
        return Storage::disk('public')->url($this->image_path);
    }

    public function phoneImageUrl(): string
    {
        return Storage::disk('public')->url($this->image_phone_path);
    }
}
