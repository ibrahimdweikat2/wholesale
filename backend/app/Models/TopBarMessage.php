<?php

namespace App\Models;

use App\Enums\TopBarColor;
use App\Enums\TopBarLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $text_desktop
 * @property string $text_mobile
 * @property TopBarLink $link_target
 * @property string|null $link_text
 * @property TopBarColor $color
 * @property bool $is_live
 * @property bool $show_everywhere
 * @property Carbon|null $published_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $unpublished_at
 */
class TopBarMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'color' => TopBarColor::class,
            'link_target' => TopBarLink::class,
            'is_live' => 'boolean',
            'show_everywhere' => 'boolean',
            'published_at' => 'datetime',
            'unpublished_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** Switched on, and before the end of its last day. */
    public function isShown(): bool
    {
        return $this->is_live && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public static function current(): ?self
    {
        return self::whereNotNull('published_at')->latest('published_at')->latest('id')->first();
    }
}
