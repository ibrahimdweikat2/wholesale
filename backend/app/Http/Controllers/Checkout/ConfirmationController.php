<?php

namespace App\Http\Controllers\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CardPayments;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\PaymentIntent;
use Throwable;

class ConfirmationController extends Controller
{
    public function __invoke(Request $request, Order $order, CardPayments $cards): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);

        // Back from Stripe: ask now instead of waiting for the webhook.
        if ($order->payment_method === PaymentMethod::Card && $order->status === OrderStatus::AwaitingPayment && $this->needsPayment($order, $cards)) {
            return $this->goTo('/checkout/orders/'.$order->number.'/pay');
        }
        if ($order->status === OrderStatus::Cancelled) {
            $this->toast('Order '.$order->number.' was cancelled.', 'info');

            return $this->goTo('/account/orders/'.$order->number);
        }

        $card = $order->payment_method === PaymentMethod::Card;
        $zelle = $order->payment_method === PaymentMethod::Zelle;
        $paid = $order->status !== OrderStatus::AwaitingPayment;
        $payments = Settings::group('payments');

        $timeline = $card
            ? [['Placed', 'Just now', true], ['Paid', $paid ? 'Card charged' : 'Processing', $paid], ['Packing', 'Today', false], ['Shipped', 'Tracking by email', false]]
            : [['Placed', 'Just now', true], ['Awaiting payment', $zelle ? 'Usually same day' : 'Check clearing, 3–5 business days', false], ['Packing', 'After payment', false], ['Shipped', 'Tracking by email', false]];

        return $this->page([
            'order' => [
                'number' => $order->number,
                'total' => Money::format($order->total_cents),
                'method' => $order->payment_method->value,
                'paid' => $paid,
                'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, M j'),
            ],
            'doneLine' => match (true) {
                $card && $paid => 'Payment received. We are packing it now and will email tracking.',
                $card => 'Your card payment is processing. We will email you as soon as it clears.',
                $zelle => 'We are holding your stock for '.Settings::get('order_rules.hold_business_days').' business days while the payment arrives.',
                default => 'We have the photo of your check, so there is nothing to mail. We ship once it clears, usually 3–5 business days.',
            },
            'pay' => $zelle ? [
                'title' => 'PAY WITH ZELLE',
                'text' => 'Send the amount with Zelle to '.$payments['zelle_handle'].' and put the order number in the memo. We ship as soon as it lands.',
            ] : null,
            'timeline' => array_map(fn ($t) => ['name' => $t[0], 'sub' => $t[1], 'done' => $t[2]], $timeline),
        ]);
    }

    /** True when the buyer still has to enter a card. If Stripe cannot be reached the page says "processing". */
    private function needsPayment(Order $order, CardPayments $cards): bool
    {
        try {
            $intent = $cards->sync($order);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return $order->status === OrderStatus::AwaitingPayment && $intent?->status !== PaymentIntent::STATUS_PROCESSING;
    }
}
