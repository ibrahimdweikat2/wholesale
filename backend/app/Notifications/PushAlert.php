<?php

namespace App\Notifications;

use App\Enums\PushTopic;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * One notification on the devices of a person, also when the site is closed. The wording for every event
 * lives in App\Notifications\Alerts; frontend/public/sw.js shows it.
 */
final class PushAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** Google, Apple and the others keep it this long for a device that is off. */
    private const SECONDS_TO_LIVE = 48 * 3600;

    public int $tries = 3;

    public function __construct(
        public readonly PushTopic $topic,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $tag,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    /** Between queueing and sending, an admin can lose that role or a store its approval. */
    public function shouldSend(User $notifiable): bool
    {
        return (bool) $notifiable->fresh()?->hears($this->topic);
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            // Devices show two or three lines, and the push services refuse messages over 4 KB.
            ->title(Str::limit($this->title, 80))
            ->body(Str::limit($this->body, 180))
            ->tag($this->tag)
            ->data(['url' => $this->url])
            ->options(['TTL' => self::SECONDS_TO_LIVE, 'urgency' => 'high']);
    }
}
