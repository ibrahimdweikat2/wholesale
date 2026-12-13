<?php

namespace App\Enums;

enum BaseUnit: string
{
    case Piece = 'piece';
    case Pack = 'pack';
    case Bottle = 'bottle';

    public function plural(int $n): string
    {
        return $n === 1 ? $this->value : $this->value.'s';
    }
}
