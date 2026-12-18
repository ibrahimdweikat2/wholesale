<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => '#CDEFE3',
            self::Draft => '#E6E6E2',
            self::Archived => '#FCDCC5',
        };
    }
}
