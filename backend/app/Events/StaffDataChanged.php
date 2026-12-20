<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;

/**
 * Something on the screens of the back office changed: an order, a payment, an application, a store.
 * It says nothing about what changed. The open screens ask the API again, which checks who is asking.
 */
final class StaffDataChanged implements ShouldBroadcastNow, ShouldRescue
{
    /** Sent once per request, after the answer, so nobody waits for it and the database is up to date. */
    public static function announce(): void
    {
        defer(fn () => event(new self), 'staff-data-changed', always: true);
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('staff');
    }

    public function broadcastAs(): string
    {
        return 'changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
