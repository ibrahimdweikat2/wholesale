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

    public function isOffline(): bool
    {
        return $this !== self::Card;
    }

    public function initialPaymentStatus(): PaymentStatus
    {
        return match ($this) {
            self::Card => PaymentStatus::Processing,
            self::Zelle, self::Check => PaymentStatus::Waiting,
        };
    }
}
