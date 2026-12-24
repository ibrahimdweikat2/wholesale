<?php

namespace App\Enums;

enum OfferTarget: string
{
    case Products = 'products';
    case Category = 'category';
    case Brand = 'brand';

    /** What the ids of the offer are compared with. */
    public function productColumn(): string
    {
        return match ($this) {
            self::Products => 'id',
            self::Category => 'category_id',
            self::Brand => 'brand_id',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Products => 'Products',
            self::Category => 'A category',
            self::Brand => 'A brand',
        };
    }
}
