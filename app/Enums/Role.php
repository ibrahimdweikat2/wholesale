<?php

namespace App\Enums;

enum Role: string
{
    case Buyer = 'buyer';
    case Admin = 'admin';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Buyer => 'Buyer',
            self::Admin => 'Admin',
            self::SuperAdmin => 'Super admin',
        };
    }
}
