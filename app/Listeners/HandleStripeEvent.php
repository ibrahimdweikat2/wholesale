<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\OrderWorkflow;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Stripe webhooks (signature already verified by Cashier). Idempotent by event id
 * through the processed_webhooks table (docs/03 §6).
 */
class HandleStripeEvent
{
    public function __construct(private readonly OrderWorkflow $workflow) {}

    public function handle(WebhookReceived $event): void
    {
        $payload = $event->payload;
        $type = (string) ($payload['type'] ?? '');
        $id = (string) ($payload['id'] ?? '');

        if (! in_array($type, ['payment_intent.succeeded', 'payment_intent.payment_failed', 'charge.refunded'], true) || $id === '') {
            return;
        }

        $fresh = DB::table('processed_webhooks')->insertOrIgnore(['id' => $id, 'type' => $type, 'processed_at' => now()]);
        if ($fresh === 0) {
            return;
        }

        $object = $payload['data']['object'] ?? [];
        $intentId = $type === 'charge.refunded' ? ($object['payment_intent'] ?? null) : ($object['id'] ?? null);
        $payment = $intentId ? Payment::with('order.company')->where('stripe_payment_intent_id', $intentId)->first() : null;
        if (! $payment) {
            return;
        }

        match ($type) {
            'payment_intent.succeeded' => $this->succeeded($payment, $object),
            'payment_intent.payment_failed' => $payment->update(['status' => PaymentStatus::Failed]),
            'charge.refunded' => $payment->update([
                'status' => ($object['amount_refunded'] ?? 0) >= $payment->amount_cents ? PaymentStatus::Refunded : $payment->status,
                'refunded_cents' => (int) ($object['amount_refunded'] ?? 0),
            ]),
        };
    }

    /** @param array<string, mixed> $intent */
    private function succeeded(Payment $payment, array $intent): void
    {
        $card = $intent['charges']['data'][0]['payment_method_details']['card'] ?? null;
        $payment->update([
            'status' => PaymentStatus::Paid,
            'confirmed_at' => now(),
            'card_brand' => $card['brand'] ?? $payment->card_brand,
            'card_last4' => $card['last4'] ?? $payment->card_last4,
        ]);

        if ($payment->order->status === OrderStatus::AwaitingPayment) {
            $this->workflow->markPaid($payment->order, null, 'Card charged · Stripe');
        }
    }
}
