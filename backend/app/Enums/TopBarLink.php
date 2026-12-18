<?php

namespace App\Enums;

enum TopBarLink: string
{
    case None = 'none';
    case Sales = 'sales';
    case Catalog = 'catalog';
    case Apply = 'apply';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No link',
            self::Sales => 'Sales',
            self::Catalog => 'Catalog',
            self::Apply => 'Apply for an account',
        };
    }

    public function url(): ?string
    {
        return match ($this) {
            self::None => null,
            self::Sales => '/sales',
            self::Catalog => '/catalog',
            self::Apply => '/apply',
        };
    }
}
