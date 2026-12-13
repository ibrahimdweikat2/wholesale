<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Processing = 'processing';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Waiting = 'waiting';
    case Mailed = 'mailed';
    case Received = 'received';
    case Cleared = 'cleared';

    public function label(): string
    {
        return match ($this) {
            self::Processing => 'Processing',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
            self::Refunded => 'Refunded',
            self::Waiting => 'Waiting',
            self::Mailed => 'In the mail',
            self::Received => 'Deposited',
            self::Cleared => 'Cleared',
        };
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::Cleared], true);
    }
}
