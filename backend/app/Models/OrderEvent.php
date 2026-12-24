<?php

namespace App\Models;

use App\Models\Concerns\OwnedThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    use OwnedThrough;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return array{class-string<Order>, string} */
    protected static function owner(): array
    {
        return [Order::class, 'order_id'];
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
