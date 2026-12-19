<?php

namespace App\Models;

use App\Enums\VisitorKind;
use Illuminate\Database\Eloquent\Model;

/**
 * One visitor on one day at the store. Written by App\Services\Visits.
 *
 * @property string $visited_on Y-m-d, in the time zone of the store
 * @property string $visitor "user:12" or "ip:<hash>"
 * @property string $ip_hash
 * @property VisitorKind $kind
 */
class SiteVisit extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => VisitorKind::class];
    }
}
