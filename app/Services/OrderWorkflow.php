<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Exceptions\InsufficientStock;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;

/** Order and payment state machines (docs/05 §8). */
final class OrderWorkflow
{
    public function __construct(private readonly Stock $stock) {}

    /** awaiting_payment → paid. Idempotent: does nothing if the order is already past payment. */
    public function markPaid(Order $order, ?User $actor = null, ?string $note = null): void
    {
        if ($order->status !== OrderStatus::AwaitingPayment) {
            return;
        }

        DB::transaction(function () use ($order, $actor, $note) {
            if ($order->hold_expired_at !== null) {
                try {
                    $this->stock->rereserve($order);
                } catch (InsufficientStock $e) {
                    throw new BusinessRuleViolation('Stock was released when the hold expired and is now short: '.$e->getMessage().' Adjust the order before marking it paid.');
                }
            }
            $order->reservations()->whereNull('released_at')->update(['expires_at' => null]);
            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now(), 'hold_expires_at' => null, 'hold_expired_at' => null]);
            $this->event($order, OrderStatus::AwaitingPayment, OrderStatus::Paid, $actor, $note);
        });

        if ($actor) {
            Audit::log('order.marked_paid', $order, ['number' => $order->number]);
        }
        Mailer::paymentConfirmed($order->fresh(['company']));
    }

    /** Move a paid order through packing → shipped → delivered. */
    public function advance(Order $order, User $actor, ?string $carrier = null, ?string $tracking = null): void
    {
        $next = $order->status->nextFulfilment();
        if ($next === null) {
            throw new BusinessRuleViolation('This order has no next fulfilment step.');
        }

        if ($next === OrderStatus::Shipped && ! $order->isPickup() && (blank($carrier) || blank($tracking))) {
            throw new BusinessRuleViolation('Enter the carrier and tracking number before marking the order shipped.');
        }

        DB::transaction(function () use ($order, $actor, $next, $carrier, $tracking) {
            $from = $order->status;
            $changes = ['status' => $next];
            match ($next) {
                OrderStatus::Packing => $changes['packing_at'] = now(),
                OrderStatus::Shipped => $changes += ['shipped_at' => now(), 'carrier' => $carrier, 'tracking_number' => $tracking],
                OrderStatus::Delivered => $changes['delivered_at'] = now(),
                default => null,
            };
            if ($next === OrderStatus::Shipped) {
                $this->stock->consume($order);
            }
            $order->update($changes);
            $this->event($order, $from, $next, $actor, $next === OrderStatus::Shipped && $tracking ? $carrier.' '.$tracking : null);
        });

        Audit::log('order.transitioned', $order, ['to' => $next->value]);
        if ($next === OrderStatus::Shipped) {
            Mailer::orderShipped($order->fresh(['company']));
        }
    }

    public function cancel(Order $order, ?User $actor, string $reason): void
    {
        if (! $order->status->isOpen() || $order->status === OrderStatus::Shipped) {
            throw new BusinessRuleViolation('Shipped, delivered or cancelled orders cannot be cancelled.');
        }

        DB::transaction(function () use ($order, $actor, $reason) {
            $from = $order->status;
            $this->stock->release($order, 'released (order cancelled)');
            $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            $order->payments()->whereIn('status', [PaymentStatus::Processing, PaymentStatus::Waiting, PaymentStatus::Mailed])
                ->update(['status' => PaymentStatus::Failed]);
            $this->event($order, $from, OrderStatus::Cancelled, $actor, $reason);
        });

        if ($actor) {
            Audit::log('order.cancelled', $order, ['reason' => $reason]);
        }
    }

    /** Give an unpaid Zelle/check order a fresh hold (re-reserving stock if it was released). */
    public function extendHold(Order $order, User $actor): void
    {
        if ($order->status !== OrderStatus::AwaitingPayment || ! $order->payment_method->isOffline()) {
            throw new BusinessRuleViolation('Only unpaid Zelle or check orders have a stock hold.');
        }

        $until = BusinessCalendar::endOfBusinessDayAfter(now(), (int) settings('order_rules.hold_business_days'));

        DB::transaction(function () use ($order, $until) {
            if ($order->hold_expired_at !== null) {
                try {
                    $this->stock->rereserve($order, $until);
                } catch (InsufficientStock $e) {
                    throw new BusinessRuleViolation($e->getMessage());
                }
            } else {
                $order->reservations()->whereNull('released_at')->whereNull('consumed_at')->update(['expires_at' => $until]);
            }
            $order->update(['hold_expires_at' => $until, 'hold_expired_at' => null]);
        });

        Audit::log('order.hold_extended', $order, ['until' => $until->toIso8601String()]);
    }

    /** Zelle: waiting → paid. Check: mailed → received → cleared (cleared = paid). */
    public function advanceOfflinePayment(Payment $payment, User $actor, ?string $reference): void
    {
        $order = $payment->order;
        if ($order->status !== OrderStatus::AwaitingPayment) {
            throw new BusinessRuleViolation('This order is not waiting for payment.');
        }

        if ($payment->method === PaymentMethod::Zelle) {
            if (blank($reference)) {
                throw new BusinessRuleViolation('Enter the Zelle confirmation before marking it paid.');
            }
            $payment->update(['status' => PaymentStatus::Paid, 'reference' => $reference, 'confirmed_at' => now(), 'confirmed_by' => $actor->id]);
            Audit::log('payment.marked_paid', $payment, ['order' => $order->number, 'reference' => $reference]);
            $this->markPaid($order, $actor, 'Zelle '.$reference);

            return;
        }

        if ($payment->method === PaymentMethod::Check) {
            if ($payment->status === PaymentStatus::Mailed) {
                if (blank($reference) && blank($payment->reference)) {
                    throw new BusinessRuleViolation('Enter the check number when you receive the check.');
                }
                $payment->update(['status' => PaymentStatus::Received, 'reference' => $reference ?: $payment->reference, 'received_at' => now()]);
                Audit::log('payment.check_received', $payment, ['order' => $order->number]);

                return;
            }
            if ($payment->status === PaymentStatus::Received) {
                $payment->update(['status' => PaymentStatus::Cleared, 'confirmed_at' => now(), 'confirmed_by' => $actor->id]);
                Audit::log('payment.check_cleared', $payment, ['order' => $order->number]);
                $this->markPaid($order, $actor, 'Check '.$payment->reference.' cleared');

                return;
            }
        }

        throw new BusinessRuleViolation('This payment cannot be advanced.');
    }

    public function event(Order $order, ?OrderStatus $from, OrderStatus $to, ?User $actor, ?string $note = null): void
    {
        OrderEvent::create([
            'order_id' => $order->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);
    }
}
