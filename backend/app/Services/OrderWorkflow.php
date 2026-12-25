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
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Order and payment state machines (docs/05 §8).
 *
 * Every change locks the order row and reads it again first, so two admins, a double click or the
 * stock-hold job cannot act on a status that has already moved on. $expected is the status the person
 * was looking at: when the order is somewhere else by now, nothing happens and they are told.
 */
final class OrderWorkflow
{
    /** A deposited check needs 3–5 business days to clear; its stock is held at least this long. */
    public const CHECK_CLEARING_DAYS = 5;

    public function __construct(private readonly Stock $stock) {}

    /** awaiting_payment → paid. Idempotent: does nothing if the order is already past payment. */
    public function markPaid(Order $order, ?User $actor = null, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $actor, $note) {
            $this->lock($order);
            if ($order->status !== OrderStatus::AwaitingPayment) {
                return;
            }

            $this->restoreStock($order, null, 'marking it paid');
            $order->reservations()->whereNull('released_at')->update(['expires_at' => null]);
            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now(), 'hold_expires_at' => null, 'hold_expired_at' => null]);
            $this->event($order, OrderStatus::AwaitingPayment, OrderStatus::Paid, $actor, $note);
            if ($actor) {
                Audit::log('order.marked_paid', $order, ['number' => $order->number]);
            }
            DB::afterCommit(fn () => Mailer::paymentConfirmed(Order::with('company')->findOrFail($order->id)));
        });
    }

    /** Settle an offline payment in one step (overview and orders shortcut): the payment and the order together. */
    public function settleOffline(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor) {
            $this->lock($order, OrderStatus::AwaitingPayment);
            if (! $order->payment_method->isOffline()) {
                throw new BusinessRuleViolation('Stripe marks card orders as paid. This one has not been charged yet.');
            }

            $payment = $order->payment()->first();
            if ($payment) {
                $payment->update([
                    'status' => $payment->method === PaymentMethod::Check ? PaymentStatus::Cleared : PaymentStatus::Paid,
                    'confirmed_at' => now(),
                    'confirmed_by' => $actor->id,
                ]);
                Audit::log('payment.marked_paid', $payment, ['order' => $order->number, 'shortcut' => true]);
            }
            $this->markPaid($order, $actor, 'Marked paid by '.$actor->name);
        });
    }

    /** Move a paid order through packing → shipped → delivered. */
    public function advance(Order $order, User $actor, ?string $carrier = null, ?string $tracking = null, ?OrderStatus $expected = null): void
    {
        DB::transaction(function () use ($order, $actor, $carrier, $tracking, $expected) {
            $this->lock($order, $expected);

            $from = $order->status;
            $next = $from->nextFulfilment();
            if ($next === null) {
                throw new BusinessRuleViolation('This order has no next fulfilment step.');
            }
            if ($next === OrderStatus::Shipped && ! $order->isPickup() && (blank($carrier) || blank($tracking))) {
                throw new BusinessRuleViolation('Enter the carrier and tracking number before marking the order shipped.');
            }

            if ($next === OrderStatus::Shipped) {
                $this->stock->consume($order);
            }
            $order->update(['status' => $next] + match ($next) {
                OrderStatus::Packing => ['packing_at' => now()],
                OrderStatus::Shipped => ['shipped_at' => now(), 'carrier' => $carrier, 'tracking_number' => $tracking],
                OrderStatus::Delivered => ['delivered_at' => now()],
                default => [],
            });
            $this->event($order, $from, $next, $actor, $next === OrderStatus::Shipped && $tracking ? $carrier.' '.$tracking : null);
            Audit::log('order.transitioned', $order, ['to' => $next->value]);
            if ($next === OrderStatus::Shipped) {
                DB::afterCommit(fn () => Mailer::orderShipped(Order::with('company')->findOrFail($order->id)));
            }
        });
    }

    /** The store changed its mind. Looked at while the order is held: it may have been paid a moment ago. */
    public function cancelByBuyer(Order $order, User $buyer): void
    {
        DB::transaction(function () use ($order, $buyer) {
            $this->lock($order);
            if (! $order->buyerMayCancel()) {
                throw new BusinessRuleViolation('This order cannot be cancelled here any more. Ask us and we help you.');
            }
            $this->cancel($order, $buyer, 'Cancelled by the store');
        });
    }

    public function cancel(Order $order, ?User $actor, string $reason): void
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $this->lock($order);
            if (! $order->status->isOpen() || $order->status === OrderStatus::Shipped) {
                throw new BusinessRuleViolation('Shipped, delivered or cancelled orders cannot be cancelled.');
            }

            $from = $order->status;
            $this->stock->release($order, 'released (order cancelled)');
            $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            // A check that is at the bank stays "Deposited": its money can still arrive.
            $order->payments()->whereIn('status', [PaymentStatus::Processing, PaymentStatus::Waiting])
                ->update(['status' => PaymentStatus::Failed]);
            $this->event($order, $from, OrderStatus::Cancelled, $actor, implode(' · ', array_filter([$reason, $order->payment()->first()?->returnStep()])));
            if ($actor) {
                Audit::log('order.cancelled', $order, ['reason' => $reason]);
            }
            DB::afterCommit(fn () => Mailer::orderCancelled(Order::with(['company', 'payment'])->findOrFail($order->id), $actor));
        });
    }

    /** Give an unpaid Zelle/check order a fresh hold (re-reserving stock if it was released). */
    public function extendHold(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order) {
            $this->lock($order);
            if ($order->status !== OrderStatus::AwaitingPayment || ! $order->payment_method->isOffline()) {
                throw new BusinessRuleViolation('Only unpaid Zelle or check orders have a stock hold.');
            }

            $until = BusinessCalendar::endOfBusinessDayAfter(now(), (int) settings('order_rules.hold_business_days'));
            $this->holdUntil($order, $until, 'extending its hold');
            Audit::log('order.hold_extended', $order, ['until' => $until->toIso8601String()]);
        });
    }

    /**
     * The hold ended without a payment: release the stock and flag the order for the admin.
     *
     * @return bool false when the order was paid, extended or cancelled in the meantime
     */
    public function expireHold(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $this->lock($order);
            if ($order->status !== OrderStatus::AwaitingPayment || $order->hold_expired_at !== null
                || $order->hold_expires_at === null || $order->hold_expires_at->isFuture()) {
                return false;
            }

            $this->stock->release($order, 'released (stock hold expired)');
            $order->update(['hold_expired_at' => now()]);
            $this->event($order, OrderStatus::AwaitingPayment, OrderStatus::AwaitingPayment, null, 'Stock hold expired; stock released');

            return true;
        });
    }

    /** Zelle: waiting → paid. Check: waiting → received (deposited) → cleared (cleared = paid). */
    public function advanceOfflinePayment(Payment $payment, User $actor, ?string $reference, ?PaymentStatus $expected = null): void
    {
        DB::transaction(function () use ($payment, $actor, $reference, $expected) {
            $order = $payment->order()->firstOrFail();
            $this->lock($order);
            $payment->refresh();

            if ($expected !== null && $payment->status !== $expected) {
                throw new BusinessRuleViolation('The payment for '.$order->number.' is already "'.mb_strtolower($payment->status->label()).'". Nothing was changed.');
            }
            if ($order->status !== OrderStatus::AwaitingPayment) {
                throw new BusinessRuleViolation('This order is not waiting for payment.');
            }

            match (true) {
                $payment->method === PaymentMethod::Zelle => $this->confirmZelle($payment, $order, $actor, $reference),
                $payment->method === PaymentMethod::Check && $payment->status === PaymentStatus::Waiting => $this->depositCheck($payment, $order, $reference),
                $payment->method === PaymentMethod::Check && $payment->status === PaymentStatus::Received => $this->clearCheck($payment, $order, $actor),
                default => throw new BusinessRuleViolation('This payment cannot be advanced.'),
            };
        });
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

    // ---------------------------------------------------------------------

    private function confirmZelle(Payment $payment, Order $order, User $actor, ?string $reference): void
    {
        $reference = blank($reference) ? null : $reference;
        $payment->update(['status' => PaymentStatus::Paid, 'reference' => $reference, 'confirmed_at' => now(), 'confirmed_by' => $actor->id]);
        Audit::log('payment.marked_paid', $payment, ['order' => $order->number, 'reference' => $reference]);
        $this->markPaid($order, $actor, $reference ? 'Zelle '.$reference : 'Zelle payment checked by '.$actor->name);
    }

    /** The bank needs a few days: keep the stock until the check can have cleared, whatever was left of the hold. */
    private function depositCheck(Payment $payment, Order $order, ?string $reference): void
    {
        if (blank($reference) && blank($payment->reference)) {
            throw new BusinessRuleViolation('Enter the check number before marking the check deposited.');
        }

        $clears = BusinessCalendar::endOfBusinessDayAfter(now(), self::CHECK_CLEARING_DAYS);
        if ($order->hold_expired_at !== null || $order->hold_expires_at === null || $order->hold_expires_at->lt($clears)) {
            $this->holdUntil($order, $clears, 'depositing the check');
        }
        $payment->update(['status' => PaymentStatus::Received, 'reference' => $reference ?: $payment->reference, 'received_at' => now()]);
        Audit::log('payment.check_deposited', $payment, ['order' => $order->number]);
    }

    private function clearCheck(Payment $payment, Order $order, User $actor): void
    {
        $payment->update(['status' => PaymentStatus::Cleared, 'confirmed_at' => now(), 'confirmed_by' => $actor->id]);
        Audit::log('payment.check_cleared', $payment, ['order' => $order->number]);
        $this->markPaid($order, $actor, 'Check '.$payment->reference.' cleared');
    }

    private function holdUntil(Order $order, CarbonInterface $until, string $doing): void
    {
        $this->restoreStock($order, $until, $doing);
        $order->reservations()->whereNull('released_at')->whereNull('consumed_at')->update(['expires_at' => $until]);
        $order->update(['hold_expires_at' => $until, 'hold_expired_at' => null]);
    }

    /** Reserve the stock again when an expired hold released it. */
    private function restoreStock(Order $order, ?CarbonInterface $until, string $doing): void
    {
        if ($order->hold_expired_at === null) {
            return;
        }
        try {
            $this->stock->rereserve($order, $until);
        } catch (InsufficientStock $e) {
            throw new BusinessRuleViolation('Stock was released when the hold expired and is now short: '.$e->getMessage().' Adjust the order before '.$doing.'.');
        }
    }

    /** Must run inside a transaction: waits for other changes of this order, then reads its current state. */
    private function lock(Order $order, ?OrderStatus $expected = null): void
    {
        $order->setRawAttributes(Order::query()->lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
        $order->unsetRelation('payment');

        if ($expected !== null && $order->status !== $expected) {
            throw new BusinessRuleViolation($order->number.' is already "'.mb_strtolower($order->status->adminLabel()).'". Nothing was changed.');
        }
    }
}
