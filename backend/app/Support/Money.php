<?php

namespace App\Support;

final class Money
{
    /** Format integer cents as US dollars, for example 31204 → "$312.04". */
    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '−' : '';

        return $sign.'$'.number_format(abs($cents) / 100, 2);
    }

    /** Parse a user-typed amount ("$1,234.5", "24") into cents. */
    public static function parse(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_int($value)) {
            return $value * 100;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value) ?? '0';

        return (int) round(((float) $clean) * 100);
    }

    /** An amount as people type it: "24", "24.50", "$1,234.50". Not "-5", "abc" or "1,00". */
    public static function isAmount(string $value): bool
    {
        return preg_match('/^\$?(?:\d+|\d{1,3}(?:,\d{3})+)?(?:\.\d{0,2})?$/', trim($value)) === 1 && preg_match('/\d/', $value) === 1;
    }

    /** Percent of an amount using basis points, rounded half-up to the cent. */
    public static function percentOf(int $cents, int $basisPoints): int
    {
        return (int) round($cents * $basisPoints / 10000);
    }
}
