<?php

namespace App\Http\Controllers\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShippingMethod;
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

        $paid = $order->status !== OrderStatus::AwaitingPayment;
        $payments = Settings::group('payments');

        return $this->page([
            'order' => [
                'number' => $order->number,
                'placedOn' => BusinessCalendar::local($order->placed_at)->isSameDay(BusinessCalendar::local(now())) ? 'Today' : BusinessCalendar::local($order->placed_at)->format('F j'),
                'total' => Money::format($order->total_cents),
                'method' => $order->payment_method->value,
                'paid' => $paid,
                'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, F j'),
            ],
            'pay' => [
                'zelleTo' => $payments['zelle_handle'],
                'zelleName' => $payments['zelle_name'],
                'holdDays' => (int) Settings::get('order_rules.hold_business_days'),
            ],
            'pickup' => $order->shipping_method === ShippingMethod::Pickup,
            'express' => $order->shipping_method === ShippingMethod::Express,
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
