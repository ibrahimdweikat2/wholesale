<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A color of the list in the product form. Products keep their own copy of the name and the dot (product_variants), so
 * this list can change without touching them.
 *
 * @property int $id
 * @property string $name
 * @property string $hex
 * @property string $code
 */
class Color extends Model
{
    protected $guarded = [];

    /** @param Builder<self> $query */
    public function scopeNamed(Builder $query, string $name): void
    {
        $query->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))]);
    }

    /** Three letters that no other color has: Pink → PNK, Rose gold → RGL, and RGL2 when RGL is taken. */
    public static function newCode(string $name): string
    {
        $words = explode(' ', trim((string) preg_replace('/[^A-Z0-9]+/', ' ', Str::upper(Str::ascii($name)))));
        // The first letter of every word but the last, then the last word without its vowels.
        $last = (string) array_pop($words);
        $start = implode('', array_map(fn (string $w) => $w[0] ?? '', $words));
        $code = substr($start.substr($last, 0, 1).preg_replace('/[AEIOU]/', '', substr($last, 1)), 0, 3);
        if (strlen($code) < 2) {
            $code = substr($start.$last, 0, 3);
        }
        $code = strlen($code) < 2 ? 'COL' : $code;

        for ($n = 1; self::where('code', $code.($n > 1 ? $n : ''))->exists(); $n++);

        return $code.($n > 1 ? $n : '');
    }
}
