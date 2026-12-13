<?php

namespace App\Enums;

enum BusinessType: string
{
    case BeautySupply = 'beauty_supply';
    case Retail = 'retail';
    case Salon = 'salon';
    case NailSalon = 'nail_salon';
    case BraidingSalon = 'braiding_salon';
    case Boutique = 'boutique';
    case Pharmacy = 'pharmacy';
    case Convenience = 'convenience';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::BeautySupply => 'Beauty supply store',
            self::Retail => 'Retail store',
            self::Salon => 'Salon',
            self::NailSalon => 'Nail salon',
            self::BraidingSalon => 'Braiding salon',
            self::Boutique => 'Boutique',
            self::Pharmacy => 'Pharmacy',
            self::Convenience => 'Convenience store',
            self::Online => 'Online shop',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
