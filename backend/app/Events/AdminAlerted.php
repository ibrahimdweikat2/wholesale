<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;

/** An alert with a sound in the open back office of the admins (App\Notifications\Alerts). */
final class AdminAlerted implements ShouldBroadcastNow, ShouldRescue
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $tag,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('admin-alerts');
    }

    public function broadcastAs(): string
    {
        return 'alert';
    }
}
