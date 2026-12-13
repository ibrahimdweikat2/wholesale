<?php

namespace App\Enums;

enum CompanyStatus: string
{
    case Pending = 'pending';
    case InfoRequested = 'info_requested';
    case Approved = 'approved';
    case Declined = 'declined';
    case OnHold = 'on_hold';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for review',
            self::InfoRequested => 'Asked for a document',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::OnHold => 'On hold',
        };
    }

    public function seesPrices(): bool
    {
        return in_array($this, [self::Approved, self::OnHold], true);
    }
}
