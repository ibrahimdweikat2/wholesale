<?php

namespace App\Enums;

enum SellingUnitType: string
{
    case Single = 'single';
    case Display = 'display';
    case Carton = 'carton';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Single piece or pack',
            self::Display => 'Display box',
            self::Carton => 'Carton',
        };
    }
}
