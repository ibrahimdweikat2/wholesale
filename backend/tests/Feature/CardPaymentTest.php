<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesStripe;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Paying by card (docs/03 §6). Stripe is a small fake behind the real SDK. */
class CardPaymentTest extends TestCase
{
    use FakesStripe, RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->fakeStripe();
        $this->buyer = $this->user('buyer@lumiere.test');
    }

    public function test_the_buyer_pays_by_card_and_the_return_page_confirms_it(): void
    {
        $order = $this->placeCardOrder();

        $this->pay($order)->assertOk()
            ->assertJsonPath('clientSecret', 'pi_1_secret')
            ->assertJsonPath('order.total', '$312.04')
            ->assertJsonPath('error', null);

        $sent = $this->stripe->intents['pi_1'];
        $this->assertSame(31204, $sent['amount']);
        $this->assertSame('usd', $sent['currency']);
        $this->assertSame(['card'], $sent['allowed_payment_method_types']);
        $this->assertSame($order->number, $sent['metadata']['order_number']);
        $this->assertSame($this->buyer->company->fresh()->stripe_id, $sent['customer'], 'each store is one Stripe customer');

        $this->stripe->pay('pi_1');
        $this->placed($order)->assertOk()->assertJsonPath('order.paid', true);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment->status);
        $this->assertSame(['visa', '4242'], [$order->payment->card_brand, $order->payment->card_last4]);
        $received = Notification::sent($this->buyer, Notice::class, fn (Notice $n) => $n->subject === 'Payment received for '.$order->number);
        $this->assertCount(1, $received, 'one email, not one per visit');
    }

    public function test_reloading_the_pay_screen_never_creates_a_second_charge(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->pay($order)->assertJsonPath('clientSecret', 'pi_1_secret');
        $this->assertSame(1, $this->stripe->count('post', '/v1/payment_intents'));

        // Paid, but the buyer opens the pay screen again before any webhook.
        $this->stripe->pay('pi_1');
        $this->pay($order)->assertJsonPath('redirect', "/orders/{$order->number}/placed");
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_a_declined_card_keeps_the_order_open_and_can_be_retried(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->set('pi_1', ['last_payment_error' => ['code' => 'card_declined', 'message' => 'Your card was declined.']]);

        // Back from a failed 3D Secure page: not "order placed", but the card form with the reason.
        $this->placed($order)->assertJsonPath('redirect', "/checkout/orders/{$order->number}/pay");
        $this->pay($order)->assertJsonPath('declined', 'Your card was declined.')->assertJsonPath('clientSecret', 'pi_1_secret');
        $this->assertSame(PaymentStatus::Failed, $order->payment->fresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);

        $this->stripe->pay('pi_1');
        $this->placed($order)->assertJsonPath('order.paid', true);
        $this->assertSame(PaymentStatus::Paid, $order->payment->fresh()->status);
    }

    public function test_the_webhook_marks_the_order_paid_once(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->pay('pi_1');

        $this->webhook('evt_1', 'payment_intent.succeeded', ['id' => 'pi_1'])->assertOk();
        $this->webhook('evt_1', 'payment_intent.succeeded', ['id' => 'pi_1'])->assertOk();
        // An older "failed" event that arrives late does not undo the payment.
        $this->webhook('evt_0', 'payment_intent.payment_failed', ['id' => 'pi_1'])->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment->fresh()->status);
        $this->assertSame(1, $order->events()->where('to_status', 'paid')->count());
    }

    public function test_forged_webhooks_are_refused(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);

        // Wrong signature.
        $this->webhook('evt_1', 'payment_intent.succeeded', ['id' => 'pi_1'], 'whsec_guess')->assertForbidden();
        // Right signature, but Stripe itself says the order is unpaid.
        $this->webhook('evt_2', 'payment_intent.succeeded', ['id' => 'pi_1', 'status' => 'succeeded'])->assertOk();
        // No secret on the server: nothing is accepted.
        config(['cashier.webhook.secret' => null]);
        $this->webhook('evt_3', 'payment_intent.succeeded', ['id' => 'pi_1'])->assertForbidden();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
    }

    public function test_a_webhook_that_fails_is_processed_when_stripe_sends_it_again(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->pay('pi_1');

        $this->stripe->down = true;
        $this->webhook('evt_1', 'payment_intent.succeeded', ['id' => 'pi_1'])->assertServerError();
        $this->stripe->down = false;
        $this->webhook('evt_1', 'payment_intent.succeeded', ['id' => 'pi_1'])->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_refunds_made_in_stripe_are_recorded(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->pay('pi_1');
        $this->placed($order);

        $this->stripe->pay('pi_1', refunded: 1000);
        $this->webhook('evt_1', 'charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1'])->assertOk();
        $this->assertSame([PaymentStatus::Paid, 1000], [$order->payment->fresh()->status, $order->payment->fresh()->refunded_cents]);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status, 'a part back is a discount, the order goes on');
        $variant = $order->reservations()->first()->variant;
        $reserved = $variant->stock_reserved;

        $this->stripe->pay('pi_1', refunded: 31204);
        $this->webhook('evt_2', 'charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1'])->assertOk();
        $this->assertSame(PaymentStatus::Refunded, $order->payment->fresh()->status);
        $this->assertSame(2, AuditLog::where('action', 'payment.refunded')->count());

        // All of it back: nobody packs the order, its products are for sale again and the store hears about it once.
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertLessThan($reserved, $variant->fresh()->stock_reserved);
        $this->webhook('evt_3', 'charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1'])->assertOk();
        $mails = Notification::sent($this->buyer, Notice::class, fn (Notice $n) => $n->subject === 'Order '.$order->number.' was cancelled');
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('We sent $312.04 back to your card.', implode(' ', $mails->first()->lines));
    }

    public function test_a_refund_after_shipping_leaves_the_order_as_it_is(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->pay('pi_1');
        $this->placed($order);
        $order->update(['status' => OrderStatus::Shipped]);

        $this->stripe->pay('pi_1', refunded: 31204);
        $this->webhook('evt_1', 'charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1'])->assertOk();

        $this->assertSame([OrderStatus::Shipped, PaymentStatus::Refunded], [$order->fresh()->status, $order->payment->fresh()->status]);
    }

    public function test_abandoned_orders_are_cancelled_and_can_no_longer_be_paid(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $variant = $order->reservations()->first()->variant;
        $reserved = $variant->stock_reserved;

        $this->travel(61)->minutes();
        $this->artisan('orders:process-holds')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame('canceled', $this->stripe->intents['pi_1']['status'], 'an open tab cannot charge the buyer any more');
        $this->assertLessThan($reserved, $variant->fresh()->stock_reserved);
        $this->pay($order)->assertJsonPath('redirect', "/orders/{$order->number}/placed");
        $this->placed($order)->assertJsonPath('redirect', "/account/orders/{$order->number}");
    }

    public function test_a_paid_order_is_not_cancelled_when_the_buyer_closed_the_tab(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $this->stripe->pay('pi_1'); // no webhook, no return page

        $this->travel(61)->minutes();
        $this->stripe->down = true;
        $this->artisan('orders:process-holds')->assertSuccessful();
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status, 'Stripe did not answer: wait');

        $this->stripe->down = false;
        $this->artisan('orders:process-holds')->assertSuccessful();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_admins_cannot_cancel_or_mark_paid_behind_stripes_back(): void
    {
        $order = $this->placeCardOrder();
        $this->pay($order);
        $admin = $this->user('admin@lumiere.test');

        $this->flushSession();
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'awaiting_payment'])->assertJsonPath('toast.type', 'error');
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);

        $this->stripe->pay('pi_1');
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->number}/cancel", ['reason' => 'Store asked'])->assertJsonPath('toast.type', 'warning');
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);

        // A paid order can be cancelled; the refund is made in Stripe.
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->number}/cancel", ['reason' => 'Store asked'])
            ->assertJsonPath('toast.message', fn (string $m) => str_contains($m, 'Refund the card in Stripe'));
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_stripe_being_down_keeps_the_order(): void
    {
        $order = $this->placeCardOrder();
        $this->stripe->down = true;

        $this->pay($order)->assertOk()->assertJsonPath('clientSecret', null)
            ->assertJsonPath('error', fn (string $e) => str_contains($e, 'Your order is saved'));
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
    }

    public function test_other_stores_cannot_open_the_pay_screen(): void
    {
        $order = $this->placeCardOrder();
        $other = $this->user('glow@lumiere.test');

        $this->flushSession();
        $this->actingAs($other)->getJson("/api/checkout/orders/{$order->number}/pay")->assertNotFound();
        $this->assertSame([], $this->stripe->intents);
    }

    private function placeCardOrder(): Order
    {
        $this->actingAs($this->buyer)->postJson('/api/checkout', [
            'address_id' => $this->buyer->company->addresses()->first()->id, 'shipping_method' => 'ground', 'payment_method' => 'card',
        ])->assertOk()->assertJsonPath('redirect', fn (string $path) => str_ends_with($path, '/pay'));

        return Order::where('company_id', $this->buyer->company_id)->latest('id')->firstOrFail();
    }

    private function pay(Order $order): TestResponse
    {
        return $this->getJson("/api/checkout/orders/{$order->number}/pay");
    }

    private function placed(Order $order): TestResponse
    {
        return $this->getJson("/api/orders/{$order->number}/placed");
    }

    /** @param array<string, mixed> $object */
    private function webhook(string $id, string $type, array $object, string $secret = 'whsec_fake'): TestResponse
    {
        $body = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $time = time();

        return $this->call('POST', '/stripe/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret),
        ], content: $body);
    }
}
