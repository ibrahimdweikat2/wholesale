<?php

namespace App\Enums;

enum BaseUnit: string
{
    case Piece = 'piece';
    case Pack = 'pack';
    case Bottle = 'bottle';
    /** A box of 12 that is never split: stock and orders count whole dozens. */
    case Dozen = 'dozen';

    /** "3 dozen", not "3 dozens". */
    public function plural(int $n): string
    {
        return $n === 1 || $this === self::Dozen ? $this->value : $this->value.'s';
    }
}
