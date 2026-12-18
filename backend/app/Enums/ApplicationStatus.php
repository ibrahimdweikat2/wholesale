<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Pending = 'pending';
    case InfoRequested = 'info_requested';
    case Approved = 'approved';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::InfoRequested => 'Asked for a document',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => '#F9D3DF',
            self::InfoRequested => '#F6EBB5',
            self::Approved => '#CDEFE3',
            self::Declined => '#E6E6E2',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::InfoRequested], true);
    }
}
