<?php

namespace Tests\Feature;

use App\Domain\Pricing\OfferResolver;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use App\Models\User;
use App\Notifications\Notice;
use App\Services\CartService;
use App\Services\OrderWorkflow;
use App\Services\PlaceOrder;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Money, stock and order state stay right when people click twice, work at the same time or come back late (docs/05 §7–8). */
class OrderSafetyTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Notification::fake(); // forget the emails of the seeded orders
        $this->buyer = $this->user('buyer@lumiere.test');
        $this->admin = $this->user('admin@lumiere.test');
    }

    // --- Stale and repeated clicks ------------------------------------------------

    public function test_a_second_click_on_mark_deposited_does_not_clear_the_check(): void
    {
        $payment = $this->order('LW-10479')->payment;
        $click = fn () => $this->actingAs($this->admin)->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'waiting', 'reference' => '1042'])->assertOk();

        $click()->assertJsonPath('toast.type', 'success');
        $click()->assertJsonPath('toast.type', 'error');

        $this->assertSame(PaymentStatus::Received, $payment->fresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $payment->order->fresh()->status);
    }

    public function test_a_second_click_on_an_order_step_changes_nothing(): void
    {
        $order = $this->order('LW-10474');
        $step = fn (string $seen) => $this->actingAs($this->admin)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => $seen])->assertOk();

        $step('awaiting_payment')->assertJsonPath('toast.type', 'success');
        $step('awaiting_payment')->assertJsonPath('toast.type', 'error');
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);

        // A pickup order goes from packing to "ready for pickup" without a form, so a double click used to ship it.
        $pickup = $this->order('LW-10480');
        $start = fn () => $this->actingAs($this->admin)->postJson("/api/admin/orders/{$pickup->number}/transition", ['expected_status' => 'paid'])->assertOk();
        $start();
        $start()->assertJsonPath('toast.type', 'error');
        $this->assertSame(OrderStatus::Packing, $pickup->fresh()->status);

        $this->postJson("/api/admin/orders/{$order->number}/transition")->assertJsonValidationErrorFor('expected_status');
    }

    // --- Payment and order together -----------------------------------------------

    public function test_a_payment_is_not_confirmed_when_the_order_cannot_be_paid(): void
    {
        $order = $this->expireHold('LW-10474');
        $this->sellOut($order);

        $this->actingAs($this->admin)->postJson("/api/admin/payments/{$order->payment->id}/advance", ['expected_status' => 'waiting', 'reference' => 'ZL-9'])
            ->assertOk()->assertJsonPath('toast.type', 'error');
        $this->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'awaiting_payment'])->assertJsonPath('toast.type', 'error');

        $this->assertSame(PaymentStatus::Waiting, $order->payment->fresh()->status, 'it stays under "To confirm"');
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
        Notification::assertNotSentTo($order->company->owner, Notice::class, fn (Notice $n) => str_contains($n->subject, 'Payment received'));
    }

    public function test_paying_twice_at_once_reserves_the_stock_once(): void
    {
        $order = $this->expireHold('LW-10474');
        $units = (int) $order->reservations()->sum('quantity');
        $variant = $order->reservations()->firstOrFail()->variant;
        $before = $variant->stock_reserved;

        // Two requests that both read the order before either of them changed it.
        [$first, $second] = [$this->order('LW-10474'), $this->order('LW-10474')];
        app(OrderWorkflow::class)->markPaid($first, $this->admin);
        app(OrderWorkflow::class)->markPaid($second, $this->admin);

        $this->assertSame($units, $this->reserved($order));
        $this->assertSame($before + 72, $variant->fresh()->stock_reserved);
        $this->assertSame(1, $order->events()->where('to_status', 'paid')->count());
    }

    public function test_the_hold_job_leaves_an_order_alone_that_was_just_paid(): void
    {
        $seenByTheJob = $this->order('LW-10474');
        $this->travelTo($seenByTheJob->hold_expires_at->addMinute());
        $reserved = $this->reserved($seenByTheJob);

        app(OrderWorkflow::class)->markPaid($this->order('LW-10474'), $this->admin);

        $this->assertFalse(app(OrderWorkflow::class)->expireHold($seenByTheJob));
        $this->assertSame($reserved, $this->reserved($seenByTheJob), 'the paid order keeps its stock');
        $this->assertNull($this->order('LW-10474')->hold_expired_at);
    }

    // --- Holds --------------------------------------------------------------------

    public function test_an_extended_hold_gets_its_own_warning(): void
    {
        $order = $this->order('LW-10474');
        $warnings = fn () => Notification::sent($order->company->owner, Notice::class, fn (Notice $n) => $n->subject === 'Your stock hold for LW-10474 ends soon')->count();
        $run = function () use ($order) {
            $this->travelTo(BusinessCalendar::previousBusinessDay($order->fresh()->hold_expires_at)->addHour());
            $this->artisan('orders:process-holds')->assertSuccessful();
        };

        $run();
        $this->artisan('orders:process-holds')->assertSuccessful();
        $this->assertSame(1, $warnings(), 'once per hold');

        $this->actingAs($this->admin)->postJson('/api/admin/orders/LW-10474/extend-hold')->assertOk();
        $run();
        $this->assertSame(2, $warnings());
    }

    public function test_a_deposited_check_keeps_its_stock_while_it_clears(): void
    {
        $order = $this->order('LW-10479');
        $lastMoment = $order->hold_expires_at->subHour();
        $reserved = $this->reserved($order);
        $this->travelTo($lastMoment);

        $this->actingAs($this->admin)->postJson("/api/admin/payments/{$order->payment->id}/advance", ['expected_status' => 'waiting', 'reference' => '1042'])->assertJsonPath('toast.type', 'success');
        $this->assertTrue($order->fresh()->hold_expires_at->equalTo(BusinessCalendar::endOfBusinessDayAfter($lastMoment, OrderWorkflow::CHECK_CLEARING_DAYS)->startOfSecond()));

        $this->travelTo($lastMoment->addDays(3));
        $this->artisan('orders:process-holds')->assertSuccessful();
        $this->assertNull($order->fresh()->hold_expired_at);
        $this->assertSame($reserved, $this->reserved($order));
    }

    // --- Checkout -----------------------------------------------------------------

    public function test_products_colors_and_units_switched_off_in_the_meantime_cannot_be_bought(): void
    {
        $line = $this->buyer->cart->lines()->with(['product', 'items.variant', 'sellingUnit'])->first();
        $refused = function (string $text) {
            $this->checkout()->assertJsonValidationErrorFor('checkout')->assertJsonPath('errors.checkout.0', fn (string $m) => str_contains($m, $text));
            $this->getJson('/api/checkout')->assertOk()->assertJsonPath('redirect', '/cart')->assertJsonPath('toast.type', 'warning');
        };
        $orders = Order::count();

        $line->product->update(['status' => ProductStatus::Archived]);
        $refused('is not available');
        $this->actingAs($this->buyer)->patchJson("/api/cart/lines/{$line->id}", ['quantity' => $line->quantity + 1])->assertJsonPath('toast.type', 'error');
        $line->product->update(['status' => ProductStatus::Active]);

        $line->items->first()->variant->update(['is_active' => false]);
        $refused('That color of');
        $line->items->first()->variant->update(['is_active' => true]);

        $line->sellingUnit->update(['is_enabled' => false]);
        $refused('is not sold that way');
        $line->sellingUnit->update(['is_enabled' => true, 'price_cents' => 0]);
        $refused('has no price yet');
        $line->sellingUnit->update(['price_cents' => 2400]);

        $this->assertSame($orders, Order::withoutGlobalScopes()->count());
        $this->checkout()->assertOk();
    }

    public function test_submitting_one_cart_twice_at_once_places_one_order(): void
    {
        $place = fn () => app(PlaceOrder::class)->handle($this->buyer->fresh(), $this->input());

        // The second submit gets in just before the first one reaches the cart.
        $raced = false;
        $other = null;
        Event::listen(TransactionBeginning::class, function () use (&$raced, &$other, $place) {
            if (! $raced) {
                $raced = true;
                $other = $place();
            }
        });

        try {
            $place();
            $this->fail('The same cart was ordered twice.');
        } catch (BusinessRuleViolation $e) {
            $this->assertSame('Your order is empty.', $e->getMessage());
        }
        $this->assertInstanceOf(Order::class, $other, 'the submit that came first went through');
    }

    public function test_a_new_order_starts_with_aw_and_goes_on_from_the_older_lw_orders(): void
    {
        $this->assertSame('LW-10482', Order::orderByDesc('number')->value('number'));

        $first = app(PlaceOrder::class)->handle($this->buyer, $this->input());
        $this->assertSame('AW-10483', $first->number);

        $this->actingAs($this->buyer)->postJson('/api/account/orders/LW-10482/reorder')->assertOk();
        $second = app(PlaceOrder::class)->handle($this->buyer, $this->input());
        $this->assertSame('AW-10484', $second->number);
    }

    public function test_two_stores_never_get_the_same_order_number(): void
    {
        // Another store's order takes the number between reading the highest one and saving this order.
        $attempts = 0;
        Order::creating(function (Order $order) use (&$attempts) {
            if ($attempts++ === 0) {
                Order::withoutEvents(fn () => $this->order('LW-10420')->replicate()->fill(['number' => $order->number])->save());
            }
        });

        $order = app(PlaceOrder::class)->handle($this->buyer, $this->input());

        $this->assertSame(2, $attempts, 'refused by the unique number, then placed again');
        $this->assertSame([1, 4], [$order->payments()->count(), $order->lines()->count()]);
        $this->assertSame(0, $this->buyer->cart->lines()->count());
    }

    public function test_a_state_without_a_tax_rate_blocks_the_order_instead_of_charging_nothing(): void
    {
        $this->buyer->company->documents()->delete();
        $address = $this->buyer->company->addresses()->first();
        $address->update(['state' => 'WA']);

        $this->actingAs($this->buyer)->getJson('/api/checkout')->assertOk()->assertJsonPath('totals.taxMissing.'.$address->id, fn (string $m) => str_contains($m, 'sales tax for WA'));
        $this->checkout()->assertJsonPath('errors.checkout.0', fn (string $m) => str_contains($m, 'sales tax for WA'));

        // 0% is an answer, no rate is not.
        TaxRate::create(['state' => 'WA', 'rate_bp' => 0]);
        $this->checkout()->assertOk();
        $this->assertSame(0, Order::latest('id')->first()->tax_cents);
    }

    public function test_tax_is_charged_at_the_rate_of_the_ship_to_state(): void
    {
        $this->buyer->company->documents()->delete();

        $this->checkout()->assertOk();

        $order = Order::latest('id')->first();
        $this->assertSame([445, 1277, 28704 + 2500 + 1277], [$order->tax_rate_bp, $order->tax_cents, $order->total_cents], 'LA, 4.45% of $287.04');
    }

    public function test_zelle_and_checks_need_a_payee(): void
    {
        Settings::set('payments', ['zelle_handle' => null, 'check_payable_to' => '']);

        $this->assertSame([], array_filter(PlaceOrder::enabledMethods(), fn (PaymentMethod $m) => $m->isOffline()));
        $this->checkout()->assertJsonPath('errors.checkout.0', 'That payment method is not available.');
    }

    public function test_the_sample_payee_is_never_shown_to_a_store(): void
    {
        Settings::set('payments', ['zelle_handle' => '[payments@amana.example]', 'zelle_name' => '[Company legal name]', 'check_payable_to' => '[Company legal name]']);

        $this->checkout()->assertJsonPath('errors.checkout.0', 'That payment method is not available.');
        $page = $this->actingAs($this->buyer)->getJson('/api/checkout')->assertOk();
        $this->assertSame([], array_values(array_intersect(array_column($page->json('payments'), 'id'), ['zelle', 'check'])));
        $page->assertJsonPath('payee.zelle', null)->assertJsonPath('payee.checkPayable', null);

        // An order from before, when the sample was still offered.
        $order = Order::where('company_id', $this->buyer->company_id)->where('payment_method', 'zelle')->firstOrFail();
        $order->update(['status' => OrderStatus::AwaitingPayment]);
        $this->assertStringNotContainsString('amana.example', $this->getJson('/api/account/orders/'.$order->number)->assertOk()->content());

        $this->flushSession();
        $this->actingAs($this->admin);
        $settings = $this->getJson('/api/admin/settings')->assertOk()->json('settings');
        $this->putJson('/api/admin/settings', $settings)->assertJsonPath('errors', fn (array $e) => $e['payments.zelle_handle'][0] === 'Add the Zelle email or phone, or turn Zelle off.');
    }

    public function test_an_order_is_not_placed_for_another_total_than_the_one_on_the_screen(): void
    {
        $line = $this->buyer->cart->lines()->with('sellingUnit')->firstOrFail();
        $seen = $this->actingAs($this->buyer)->getJson('/api/checkout')->assertOk();
        $ship = collect($seen->json('delivery'))->firstWhere('id', 'ground');
        $total = $seen->json('totals.subtotal') + $ship['cents'] + $seen->json('totals.tax.'.$this->input()['address_id']);
        $orders = Order::count();

        // The price goes up while the buyer looks at the screen.
        $line->sellingUnit->increment('price_cents', 100);
        app()->forgetInstance(OfferResolver::class);
        $this->postJson('/api/checkout', ['expected_total' => $total] + $this->input())
            ->assertJsonPath('errors.checkout.0', fn (string $m) => str_starts_with($m, 'The total has changed from '.Money::format($total).' to '));
        $this->assertSame($orders, Order::count());

        $line->sellingUnit->decrement('price_cents', 100);
        app()->forgetInstance(OfferResolver::class);
        $this->postJson('/api/checkout', ['expected_total' => $total] + $this->input())->assertOk();
        $this->assertSame($total, Order::latest('id')->value('total_cents'));
    }

    public function test_the_store_hears_when_its_products_are_not_held_any_more(): void
    {
        $order = $this->order('LW-10474');
        $owner = User::where('company_id', $order->company_id)->where('company_role', 'owner')->firstOrFail();
        $this->actingAs($owner)->getJson('/api/account/orders/LW-10474')->assertJsonPath('pay.holdExpired', false)
            ->assertJsonPath('pay.holdUntil', fn ($day) => is_string($day));

        $this->expireHold('LW-10474');
        $this->getJson('/api/account/orders/LW-10474')->assertJsonPath('pay.holdExpired', true)->assertJsonPath('pay.holdUntil', null);
        $this->getJson('/api/orders/LW-10474/placed')->assertJsonPath('order.holdExpired', true)->assertJsonPath('order.holdUntil', null);
    }

    public function test_the_store_gets_an_email_when_its_order_is_cancelled(): void
    {
        $order = $this->order('LW-10474');
        $owner = User::where('company_id', $order->company_id)->where('company_role', 'owner')->firstOrFail();
        $mail = fn (string $words) => Notification::assertSentTo($owner, Notice::class, fn (Notice $n) => $n->subject === 'Order '.$order->number.' was cancelled' && str_contains(implode(' ', $n->lines), $words));

        $order->payment->update(['buyer_sent_at' => now()]);
        $this->actingAs($this->admin)->postJson('/api/admin/orders/LW-10474/cancel', ['reason' => 'Not in stock'])->assertOk()
            ->assertJsonPath('toast.message', fn (string $m) => str_contains($m, 'the store gets an email') && str_contains($m, 'If it arrives, send it back.'));
        $mail('Reason: Not in stock.');
        $mail('If you already sent the money');
    }

    public function test_a_check_at_the_bank_stays_on_the_list_when_its_order_is_cancelled(): void
    {
        $order = $this->order('LW-10479');
        $this->actingAs($this->admin)->postJson("/api/admin/payments/{$order->payment->id}/advance", ['expected_status' => 'waiting', 'reference' => '1042'])->assertJsonPath('toast.type', 'success');
        $this->postJson('/api/admin/orders/LW-10479/cancel', ['reason' => 'Store asked'])->assertOk()
            ->assertJsonPath('toast.message', fn (string $m) => str_contains($m, 'The check is at the bank. When it clears, send'));

        $this->assertSame([OrderStatus::Cancelled, PaymentStatus::Received], [$order->fresh()->status, $order->payment->fresh()->status]);
    }

    // --- Cart ---------------------------------------------------------------------

    public function test_a_buyer_can_take_less_when_stock_ran_short(): void
    {
        $line = $this->buyer->cart->lines()->whereHas('product', fn ($q) => $q->where('item_number', 'MX488'))->first();
        ProductVariant::whereKey($line->items()->first()->variant_id)->update(['stock_on_hand' => 24, 'stock_reserved' => 0]);

        $this->actingAs($this->buyer)->patchJson("/api/cart/lines/{$line->id}", ['quantity' => 7])->assertJsonPath('toast.type', 'error');
        $this->assertSame(6, $line->fresh()->quantity);
        $this->patchJson("/api/cart/lines/{$line->id}", ['quantity' => 5])->assertJsonMissingPath('toast');
        $this->assertSame(5, $line->fresh()->quantity);

        $this->checkout()->assertJsonPath('errors.checkout.0', fn (string $m) => str_contains($m, 'only 2 dozen in stock'));
    }

    public function test_quick_order_reads_every_item_number_and_reports_every_line(): void
    {
        Product::where('item_number', 'MX471')->update(['item_number' => 'SKU-471']);
        Product::where('item_number', 'MX425')->update(['item_number' => 'MX/42.5 B']);
        $quick = fn (string $text) => collect(app(CartService::class)->quickOrder($this->buyer, $text))->pluck('ok')->all();

        $this->assertSame([true, true, true], $quick("SKU, quantity, unit\nSKU-471, 2 dozen\nMX/42.5 B, 1\nMX/42.5 B 1 dozen"));
        $this->assertSame([true], $quick('SKU-471 1 dozen'), 'also on the first line');
        $this->assertSame([false, false], $quick("SKU-471\nMX999, 1"));
    }

    public function test_a_csv_row_without_a_quantity_is_reported(): void
    {
        $file = UploadedFile::fake()->createWithContent('order.csv', "\xEF\xBB\xBFsku,quantity,unit\nMX488,1,dozen\nMX471\n");

        $results = $this->actingAs($this->buyer)->post('/api/cart/quick-order', ['file' => $file], ['Accept' => 'application/json'])->assertOk()->json('quickOrder');

        $this->assertSame([true, false], array_column($results, 'ok'));
    }

    // --- Helpers ------------------------------------------------------------------

    private function order(string $number): Order
    {
        return Order::where('number', $number)->firstOrFail();
    }

    /** @return array{address_id: int, shipping_method: string, payment_method: string} */
    private function input(): array
    {
        return ['address_id' => $this->buyer->company->addresses()->firstOrFail()->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle'];
    }

    private function checkout(): TestResponse
    {
        app()->forgetInstance(OfferResolver::class);

        return $this->actingAs($this->buyer)->postJson('/api/checkout', $this->input());
    }

    /** Units on hold for an order. */
    private function reserved(Order $order): int
    {
        return (int) $order->reservations()->whereNull('released_at')->whereNull('consumed_at')->sum('quantity');
    }

    private function expireHold(string $number): Order
    {
        $order = $this->order($number);
        $this->travelTo($order->hold_expires_at->addMinute());
        $this->artisan('orders:process-holds')->assertSuccessful();

        return tap($order->fresh(), fn (Order $o) => $this->assertNotNull($o->hold_expired_at));
    }

    private function sellOut(Order $order): void
    {
        ProductVariant::whereIn('id', $order->reservations()->pluck('variant_id'))->update(['stock_on_hand' => 0]);
    }
}
