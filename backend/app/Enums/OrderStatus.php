<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Packing = 'packing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function adminLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::Paid => 'Paid · to pack',
            self::Packing => 'Packing',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function buyerLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::Paid, self::Packing => 'Processing',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Buyer-facing filter bucket. */
    public function buyerBucket(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'await',
            self::Paid, self::Packing => 'proc',
            self::Shipped => 'ship',
            self::Delivered => 'done',
            self::Cancelled => 'cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AwaitingPayment => '#FCDCC5',
            self::Paid => '#E3E8D0',
            self::Packing => '#F6EBB5',
            self::Shipped => '#D3E6F7',
            self::Delivered => '#CDEFE3',
            self::Cancelled => '#E6E6E2',
        };
    }

    /** Index on the 5-step progress bar (Placed, Paid, Packed, Shipped, Delivered). */
    public function step(): int
    {
        return match ($this) {
            self::AwaitingPayment, self::Cancelled => 0,
            self::Paid => 1,
            self::Packing => 2,
            self::Shipped => 3,
            self::Delivered => 4,
        };
    }

    /** The next fulfilment status reachable by staff (payment is handled separately). */
    public function nextFulfilment(): ?self
    {
        return match ($this) {
            self::Paid => self::Packing,
            self::Packing => self::Shipped,
            self::Shipped => self::Delivered,
            default => null,
        };
    }

    public function nextActionLabel(bool $pickup = false): ?string
    {
        return match ($this) {
            self::AwaitingPayment => 'Mark as paid',
            self::Paid => 'Start packing',
            self::Packing => $pickup ? 'Ready for pickup' : 'Mark shipped',
            self::Shipped => $pickup ? 'Mark picked up' : 'Mark delivered',
            default => null,
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Delivered, self::Cancelled], true);
    }
}
