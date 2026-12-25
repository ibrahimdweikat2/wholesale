<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit;
use Closure;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Stripe\PaymentIntent;

/**
 * Card payments through Stripe (docs/03 §6).
 *
 * Stripe decides whether an order is paid. The pay screen, the return page, the webhook and the
 * abandoned-order job all read the PaymentIntent from Stripe and record what it says, so they can
 * run in any order and any number of times.
 */
final class CardPayments
{
    /** A card order that is still unpaid after this long is cancelled and its stock released. */
    public const MINUTES_TO_PAY = 60;

    public function __construct(private readonly OrderWorkflow $workflow) {}

    /** The PaymentIntent the buyer pays: created on the first visit, reused after a reload or a declined card. */
    public function open(Order $order): PaymentIntent
    {
        return $this->locked($order, function () use ($order) {
            $payment = $order->payment()->firstOrFail();
            $intent = $this->read($order, $payment);

            return $intent === null || $intent->status === PaymentIntent::STATUS_CANCELED
                ? $this->create($order, $payment)
                : $intent;
        });
    }

    /** Record what Stripe says about the order. Null when the buyer never opened the pay screen. */
    public function sync(Order $order): ?PaymentIntent
    {
        return $this->locked($order, fn () => $this->read($order, $order->payment()->firstOrFail()));
    }

    /**
     * Cancel a card order that was not paid. Its PaymentIntent is closed first, so a pay screen left
     * open in another tab cannot charge the buyer for a cancelled order.
     *
     * @return bool false when the order was kept, because the card was charged or the charge is still processing
     */
    public function cancelUnpaid(Order $order, ?User $actor, string $reason): bool
    {
        return $this->locked($order, function () use ($order, $actor, $reason) {
            $payment = $order->payment()->firstOrFail();
            $intent = $this->read($order, $payment);

            if ($order->status !== OrderStatus::AwaitingPayment) {
                // Cancelled just now when the charge was given back in Stripe.
                return $order->status === OrderStatus::Cancelled;
            }
            if ($intent && in_array($intent->status, [PaymentIntent::STATUS_SUCCEEDED, PaymentIntent::STATUS_PROCESSING], true)) {
                return false;
            }
            if ($intent && $intent->status !== PaymentIntent::STATUS_CANCELED) {
                Cashier::stripe()->paymentIntents->cancel($intent->id, ['cancellation_reason' => 'abandoned']);
            }

            $this->workflow->cancel($order, $actor, $reason);

            return true;
        });
    }

    private function create(Order $order, Payment $payment): PaymentIntent
    {
        $company = $order->company;
        if (! $company->hasStripeId()) {
            $company->createAsStripeCustomer();
        }

        $intent = Cashier::stripe()->paymentIntents->create([
            'amount' => $payment->amount_cents,
            'currency' => (string) config('cashier.currency'),
            'customer' => (string) $company->stripe_id,
            // Cards only (Apple Pay and Google Pay count as cards). The buyer chose "Card", and the
            // stock is held for an hour, which rules out methods that clear days later.
            'allowed_payment_method_types' => ['card'],
            'description' => 'Order '.$order->number,
            'metadata' => ['order_id' => (string) $order->id, 'order_number' => $order->number],
        ], [
            // If the answer is lost on the way back, asking again returns the same PaymentIntent.
            'idempotency_key' => implode('-', ['order', $order->id, $order->created_at->timestamp, $payment->stripe_payment_intent_id ?? 'first']),
        ]);

        $payment->update(['stripe_payment_intent_id' => $intent->id, 'status' => PaymentStatus::Processing]);

        return $intent;
    }

    private function read(Order $order, Payment $payment): ?PaymentIntent
    {
        if (! $payment->stripe_payment_intent_id) {
            return null;
        }

        $intent = Cashier::stripe()->paymentIntents->retrieve($payment->stripe_payment_intent_id, ['expand' => ['latest_charge']]);

        if ($intent->status === PaymentIntent::STATUS_SUCCEEDED) {
            $this->recordCharge($order, $payment, $intent);
        } elseif (isset($intent->last_payment_error) && ! $payment->status->isSettled()) {
            $payment->update(['status' => PaymentStatus::Failed]);
        }

        return $intent;
    }

    private function recordCharge(Order $order, Payment $payment, PaymentIntent $intent): void
    {
        $charge = $intent->latest_charge;
        $card = $charge->payment_method_details->card ?? null;
        $refunded = (int) ($charge->amount_refunded ?? 0);
        $firstTime = $payment->confirmed_at === null;

        if ($refunded > $payment->refunded_cents) {
            Audit::log('payment.refunded', $payment, ['order' => $order->number, 'refunded_cents' => $refunded]);
        }

        $payment->update([
            'status' => $refunded >= $payment->amount_cents ? PaymentStatus::Refunded : PaymentStatus::Paid,
            'confirmed_at' => $payment->confirmed_at ?? now(),
            'card_brand' => $card->brand ?? $payment->card_brand,
            'card_last4' => $card->last4 ?? $payment->card_last4,
            'refunded_cents' => $refunded,
        ]);

        if ($payment->status === PaymentStatus::Paid) {
            $this->workflow->markPaid($order, null, 'Card charged · Stripe');
        }
        if ($firstTime && $order->status === OrderStatus::Cancelled && $payment->status === PaymentStatus::Paid) {
            $this->workflow->event($order, OrderStatus::Cancelled, OrderStatus::Cancelled, null, 'Card charged after the order was cancelled. Refund it in Stripe.');
        }
        // All of the money went back before the boxes left: nobody packs this order any more.
        if ($payment->status === PaymentStatus::Refunded && in_array($order->status, [OrderStatus::AwaitingPayment, OrderStatus::Paid, OrderStatus::Packing], true)) {
            $this->workflow->cancel($order, null, 'The card payment was refunded');
        }
    }

    /**
     * One request at a time per order: the webhook and the buyer's return page usually arrive together.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function locked(Order $order, Closure $work): mixed
    {
        return Cache::lock('card-payment:'.$order->id, 90)->block(15, function () use ($order, $work) {
            $order->refresh();

            return $work();
        });
    }
}
