<?php

namespace App\Http\Controllers\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CardPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\PaymentIntent;
use Throwable;

/** Card step of the checkout: the PaymentIntent for Stripe's Payment Element (docs/03 §6). */
class CardPaymentController extends Controller
{
    public function show(Request $request, Order $order, CardPayments $cards): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        abort_unless($order->payment_method === PaymentMethod::Card, 404);

        $intent = null;
        $error = null;
        if ($order->status === OrderStatus::AwaitingPayment) {
            try {
                $intent = $cards->open($order);
            } catch (Throwable $e) {
                report($e);
                $error = 'We could not reach the card processor. Your order is saved: try again in a minute.';
            }
        }

        if ($order->status !== OrderStatus::AwaitingPayment || $intent?->status === PaymentIntent::STATUS_PROCESSING) {
            return $this->goTo('/orders/'.$order->number.'/placed');
        }

        $payBy = $order->placed_at->addMinutes(CardPayments::MINUTES_TO_PAY);

        return $this->page([
            'order' => OrderController::presentDetail($order->load(['lines.items', 'lines.product'])),
            'minutes' => CardPayments::MINUTES_TO_PAY,
            'clientSecret' => $intent?->client_secret,
            'publishableKey' => config('cashier.key'),
            'returnUrl' => frontend_url('/orders/'.$order->number.'/placed'),
            'payBy' => $payBy->isFuture() ? $payBy->toIso8601String() : null,
            // Why the last attempt failed, for example after the bank's 3D Secure page.
            'declined' => $intent?->last_payment_error->message ?? null,
            'error' => $error,
        ]);
    }
}
