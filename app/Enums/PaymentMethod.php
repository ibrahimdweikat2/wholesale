<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Card = 'card';
    case Zelle = 'zelle';
    case Check = 'check';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Card => '#CDEFE3',
            self::Zelle => '#D3E6F7',
            self::Check => '#F6EBB5',
        };
    }

    public function isOffline(): bool
    {
        return $this !== self::Card;
    }

    public function initialPaymentStatus(): PaymentStatus
    {
        return match ($this) {
            self::Card => PaymentStatus::Processing,
            self::Zelle => PaymentStatus::Waiting,
            self::Check => PaymentStatus::Mailed,
        };
    }
}
