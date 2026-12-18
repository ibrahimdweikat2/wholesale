<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $group
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
