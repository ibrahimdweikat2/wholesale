<?php

namespace App\Listeners;

use App\Models\Payment;
use App\Services\CardPayments;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Stripe webhooks (docs/03 §6). An event only says which payment changed; the amount and the status
 * are read from Stripe again, so late, repeated or out-of-order events cannot record a wrong state.
 */
class HandleStripeEvent
{
    public function __construct(private readonly CardPayments $cards) {}

    public function handle(WebhookReceived $event): void
    {
        // Cashier checks the signature only when a secret is set. Without one anybody could post events here.
        abort_if(blank(config('cashier.webhook.secret')), 403, 'STRIPE_WEBHOOK_SECRET is not set.');

        $id = (string) ($event->payload['id'] ?? '');
        $type = (string) ($event->payload['type'] ?? '');
        $object = $event->payload['data']['object'] ?? [];

        $intentId = match ($type) {
            'payment_intent.succeeded', 'payment_intent.payment_failed' => $object['id'] ?? null,
            'charge.refunded' => $object['payment_intent'] ?? null,
            default => null,
        };
        if (! $intentId || DB::table('processed_webhooks')->where('id', $id)->exists()) {
            return;
        }

        $payment = Payment::with('order')->where('stripe_payment_intent_id', $intentId)->first();
        if ($payment) {
            // A failure here answers with an error, and Stripe sends the event again later.
            $this->cards->sync($payment->order);
        }

        DB::table('processed_webhooks')->insertOrIgnore(['id' => $id, 'type' => $type, 'processed_at' => now()]);
    }
}
