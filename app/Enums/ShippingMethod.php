<?php

namespace App\Enums;

enum ShippingMethod: string
{
    case Ground = 'ground';
    case Express = 'express';
    case Pickup = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Ground => 'Ground',
            self::Express => 'Express',
            self::Pickup => 'Pick up at the warehouse',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Ground => 'Ground',
            self::Express => 'Express',
            self::Pickup => 'Pickup',
        };
    }
}
