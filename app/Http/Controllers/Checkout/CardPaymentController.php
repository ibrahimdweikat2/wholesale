<?php

namespace App\Http\Controllers\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Cashier\Cashier;
use Throwable;

/** Card checkout: Stripe PaymentIntent via Cashier pay(), confirmed with the Payment Element (docs/03 §6). */
class CardPaymentController extends Controller
{
    public function show(Request $request, Order $order): Response|RedirectResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        abort_unless($order->payment_method === PaymentMethod::Card, 404);

        if ($order->status !== OrderStatus::AwaitingPayment) {
            return redirect('/orders/'.$order->number.'/placed');
        }

        /** @var Payment $payment */
        $payment = $order->payment()->firstOrFail();

        try {
            $clientSecret = $this->clientSecret($order, $payment);
        } catch (Throwable $e) {
            report($e);

            return Inertia::render('checkout/pay', [
                'order' => ['number' => $order->number, 'total' => Money::format($order->total_cents)],
                'error' => 'We could not reach the card processor. Try again in a minute or choose Zelle or check.',
                'clientSecret' => null,
                'publishableKey' => config('cashier.key'),
            ]);
        }

        return Inertia::render('checkout/pay', [
            'order' => ['number' => $order->number, 'total' => Money::format($order->total_cents)],
            'clientSecret' => $clientSecret,
            'publishableKey' => config('cashier.key'),
            'returnUrl' => url('/orders/'.$order->number.'/placed'),
            'error' => null,
        ]);
    }

    private function clientSecret(Order $order, Payment $payment): string
    {
        if ($payment->stripe_payment_intent_id) {
            return Cashier::stripe()->paymentIntents->retrieve($payment->stripe_payment_intent_id)->client_secret;
        }

        $intent = $order->company->pay($order->total_cents, [
            'description' => 'Order '.$order->number,
            'metadata' => ['order_id' => $order->id, 'order_number' => $order->number],
        ]);

        $payment->update(['stripe_payment_intent_id' => $intent->id, 'status' => PaymentStatus::Processing]);

        return $intent->clientSecret();
    }
}
