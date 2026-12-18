<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $state
 * @property int $rate_bp
 */
class TaxRate extends Model
{
    protected $guarded = [];

    /**
     * @param  list<string>  $states
     * @return array<string, string|null> state => "8.25", or null when it has no rate
     */
    public static function percentByState(array $states): array
    {
        $rates = self::query()->pluck('rate_bp', 'state');
        $out = [];
        foreach ($states as $state) {
            $out[$state] = isset($rates[$state]) ? rtrim(rtrim(number_format($rates[$state] / 100, 2, '.', ''), '0'), '.') : null;
        }

        return $out;
    }

    /** @param array<string, string|int|float|null> $percents state => percent; null removes the rate */
    public static function saveStates(array $percents): void
    {
        foreach ($percents as $state => $percent) {
            if ($percent === null) {
                self::query()->where('state', $state)->delete();
            } else {
                self::query()->updateOrCreate(['state' => $state], ['rate_bp' => (int) round((float) $percent * 100)]);
            }
        }
    }
}
