<?php

namespace App\Console\Commands;

use App\Models\Offer;
use App\Support\BusinessCalendar;
use Illuminate\Console\Command;

/**
 * Offers start at midnight, which is no time for a notification. Scheduled offers tell the buyers at 9 in the
 * morning of their first day, in the time zone of the store (docs/05 §3.4).
 */
class NotifyBuyersOfOffers extends Command
{
    private const FROM = 9;

    private const UNTIL = 21;

    protected $signature = 'offers:notify-buyers';

    protected $description = 'Notify buyers of the offers that started today';

    public function handle(): int
    {
        $hour = BusinessCalendar::local(now())->hour;
        if ($hour < self::FROM || $hour >= self::UNTIL) {
            return self::SUCCESS;
        }

        $sent = Offer::query()->live()->where('notify_buyers', true)->whereNull('notified_at')->get()
            ->filter(fn (Offer $offer) => $offer->notifyBuyers())->count();
        $this->info($sent.' offers sent.');

        return self::SUCCESS;
    }
}
