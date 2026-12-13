<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Notifications\Mailer;
use App\Services\OrderWorkflow;
use App\Services\Stock;
use App\Support\BusinessCalendar;
use Illuminate\Console\Command;

/**
 * Stock holds and abandoned card orders (docs/05 §7):
 *  - cancel card orders whose payment was not confirmed within 60 minutes
 *  - warn buyers and admins one business day before a Zelle/check hold ends
 *  - release stock when a hold expires and flag the order for the admin
 */
class ProcessStockHolds extends Command
{
    protected $signature = 'orders:process-holds';

    protected $description = 'Release expired stock holds, warn about expiring ones and cancel abandoned card orders';

    public function handle(Stock $stock, OrderWorkflow $workflow): int
    {
        $abandoned = Order::where('status', OrderStatus::AwaitingPayment)
            ->where('payment_method', PaymentMethod::Card)
            ->where('placed_at', '<', now()->subMinutes(60))
            ->get();
        foreach ($abandoned as $order) {
            $workflow->cancel($order, null, 'Card payment not completed within 60 minutes');
        }

        $warned = 0;
        $open = Order::with('company')->where('status', OrderStatus::AwaitingPayment)
            ->whereIn('payment_method', [PaymentMethod::Zelle, PaymentMethod::Check])
            ->whereNotNull('hold_expires_at')->whereNull('hold_expired_at')->get();

        foreach ($open as $order) {
            $warnAt = BusinessCalendar::previousBusinessDay($order->hold_expires_at);
            if (now()->gte($order->hold_expires_at)) {
                $stock->release($order, 'released (stock hold expired)');
                $order->update(['hold_expired_at' => now()]);
                $workflow->event($order, OrderStatus::AwaitingPayment, OrderStatus::AwaitingPayment, null, 'Stock hold expired; stock released');
            } elseif (now()->gte($warnAt) && ! cache()->has('hold-warned:'.$order->id)) {
                Mailer::holdExpiring($order);
                cache()->put('hold-warned:'.$order->id, true, now()->addDays(10));
                $warned++;
            }
        }

        $this->info($abandoned->count().' abandoned card orders cancelled, '.$warned.' hold warnings sent.');

        return self::SUCCESS;
    }
}
