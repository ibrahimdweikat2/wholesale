<?php

namespace App\Support;

/** "3 bottles", "3 dozen", "3 boxes of 24": the words for what is ordered. */
final class Words
{
    public static function plural(string $word): string
    {
        return match (true) {
            str_starts_with($word, 'dozen') => $word,
            str_starts_with($word, 'box') => 'boxes'.substr($word, 3),
            default => $word.'s',
        };
    }

    public static function count(int $n, string $word): string
    {
        return $n.' '.($n === 1 ? $word : self::plural($word));
    }
}
