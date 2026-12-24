<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Notifications\Mailer;
use App\Services\CardPayments;
use App\Services\OrderWorkflow;
use App\Support\BusinessCalendar;
use Illuminate\Console\Command;
use Throwable;

/**
 * Stock holds and abandoned card orders (docs/05 §7):
 *  - cancel card orders that Stripe says are still unpaid after 60 minutes
 *  - warn buyers and admins one business day before a Zelle/check hold ends
 *  - release stock when a hold expires and flag the order for the admin
 */
class ProcessStockHolds extends Command
{
    protected $signature = 'orders:process-holds';

    protected $description = 'Release expired stock holds, warn about expiring ones and cancel abandoned card orders';

    public function handle(OrderWorkflow $workflow, CardPayments $cards): int
    {
        $abandoned = Order::where('status', OrderStatus::AwaitingPayment)
            ->where('payment_method', PaymentMethod::Card)
            ->where('placed_at', '<', now()->subMinutes(CardPayments::MINUTES_TO_PAY))
            ->get();
        $cancelled = 0;
        foreach ($abandoned as $order) {
            try {
                $cancelled += (int) $cards->cancelUnpaid($order, null, 'Card payment not completed within '.CardPayments::MINUTES_TO_PAY.' minutes');
            } catch (Throwable $e) {
                // Stripe did not answer, or the buyer paid this second: keep the order and check again on the next run.
                report($e);
            }
        }

        $warned = 0;
        $open = Order::with(['company', 'payment'])->where('status', OrderStatus::AwaitingPayment)
            ->whereIn('payment_method', [PaymentMethod::Zelle, PaymentMethod::Check])
            ->whereNotNull('hold_expires_at')->whereNull('hold_expired_at')->get();

        foreach ($open as $order) {
            $warnAt = BusinessCalendar::previousBusinessDay($order->hold_expires_at);
            // One warning per hold: an extended hold has a new end date, so it gets its own.
            $warning = 'hold-warned:'.$order->id.':'.$order->hold_expires_at->timestamp;
            if (now()->gte($order->hold_expires_at)) {
                $workflow->expireHold($order);
            } elseif (now()->gte($warnAt) && ! cache()->has($warning)) {
                Mailer::holdExpiring($order);
                cache()->put($warning, true, now()->addDays(10));
                $warned++;
            }
        }

        $this->info($cancelled.' abandoned card orders cancelled, '.$warned.' hold warnings sent.');

        return self::SUCCESS;
    }
}
