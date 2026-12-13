<?php

namespace App\Http\Controllers\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderWorkflow;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Cashier\Cashier;
use Throwable;

class ConfirmationController extends Controller
{
    public function __invoke(Request $request, Order $order, OrderWorkflow $workflow): Response
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);

        // Returning from Stripe: confirm right away instead of waiting for the webhook (idempotent).
        if ($order->payment_method === PaymentMethod::Card && $order->status === OrderStatus::AwaitingPayment && $request->filled('payment_intent')) {
            $this->syncCard($order, (string) $request->query('payment_intent'), $workflow);
            $order->refresh();
        }

        $card = $order->payment_method === PaymentMethod::Card;
        $paid = $order->status !== OrderStatus::AwaitingPayment;
        $payments = Settings::group('payments');

        $timeline = $card
            ? [['Placed', 'Just now', true], ['Paid', $paid ? 'Card charged' : 'Processing', $paid], ['Packing', 'Today', false], ['Shipped', 'Tracking by email', false]]
            : [['Placed', 'Just now', true], ['Awaiting payment', $order->payment_method === PaymentMethod::Zelle ? 'Usually same day' : '3–5 business days', false], ['Packing', 'After payment', false], ['Shipped', 'Tracking by email', false]];

        return Inertia::render('checkout/confirmation', [
            'order' => [
                'number' => $order->number,
                'total' => Money::format($order->total_cents),
                'method' => $order->payment_method->value,
                'paid' => $paid,
                'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, M j'),
            ],
            'doneLine' => $card
                ? ($paid ? 'Payment received. We are packing it now and will email tracking.' : 'Your card payment is processing. We will email you as soon as it clears.')
                : 'We are holding your stock for '.Settings::get('order_rules.hold_business_days').' business days while the payment arrives.',
            'pay' => $card ? null : [
                'title' => $order->payment_method === PaymentMethod::Zelle ? 'PAY WITH ZELLE' : 'MAIL YOUR CHECK',
                'text' => $order->payment_method === PaymentMethod::Zelle
                    ? 'Send the amount with Zelle to '.$payments['zelle_handle'].' and put the order number in the memo. We ship as soon as it lands.'
                    : 'Make the check payable to '.$payments['check_payable_to'].' and mail it to '.$payments['check_mail_to'].'. We ship once it clears.',
            ],
            'timeline' => array_map(fn ($t) => ['name' => $t[0], 'sub' => $t[1], 'done' => $t[2]], $timeline),
        ]);
    }

    private function syncCard(Order $order, string $intentId, OrderWorkflow $workflow): void
    {
        $payment = $order->payment;
        if (! $payment || $payment->stripe_payment_intent_id !== $intentId) {
            return;
        }

        try {
            $intent = Cashier::stripe()->paymentIntents->retrieve($intentId);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        if ($intent->status === 'succeeded') {
            $payment->update(['status' => PaymentStatus::Paid, 'confirmed_at' => now()]);
            $workflow->markPaid($order, null, 'Card charged · Stripe');
        }
    }
}
