<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $offer_id
 * @property int $target_id
 */
class OfferTargetRow extends Model
{
    public $timestamps = false;

    protected $table = 'offer_targets';

    protected $guarded = [];

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}
