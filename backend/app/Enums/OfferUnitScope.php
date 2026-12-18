<?php

namespace App\Enums;

enum OfferUnitScope: string
{
    case Any = 'any';
    case Single = 'single';
    case Display = 'display';
    case Carton = 'carton';

    public function label(): string
    {
        return match ($this) {
            self::Any => 'Any unit',
            self::Single => 'Piece or pack',
            self::Display => 'Display',
            self::Carton => 'Carton',
        };
    }

    public function matches(SellingUnitType $type): bool
    {
        return $this === self::Any || $this->value === $type->value;
    }
}
