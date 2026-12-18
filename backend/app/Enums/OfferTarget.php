<?php

namespace App\Enums;

enum OfferTarget: string
{
    case Products = 'products';
    case Category = 'category';
    case Brand = 'brand';

    public function label(): string
    {
        return match ($this) {
            self::Products => 'Products',
            self::Category => 'A category',
            self::Brand => 'A brand',
        };
    }
}
