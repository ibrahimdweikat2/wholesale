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

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::InfoRequested], true);
    }
}
