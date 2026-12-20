<?php

namespace App\Jobs;

use App\Models\Offer;
use App\Notifications\Alerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Makes the notifications of an offer, one for each buyer. With many buyers that takes a while, so the admin who
 * saves the offer does not wait for it, and it goes behind everything else (the queue "bulk").
 */
final class AnnounceOffer implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'bulk';

    public function __construct(public readonly Offer $offer)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(): void
    {
        Alerts::newOffer($this->offer);
    }
}
