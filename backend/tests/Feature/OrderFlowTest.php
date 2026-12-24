<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SellingUnitType;
use App\Models\AccountApplication;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Notifications\Notice;
use App\Services\CartService;
use App\Services\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** End-to-end flows through the HTTP layer (docs/09 §4). */
class OrderFlowTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
    }

    public function test_apply_approve_and_see_prices(): void
    {
        auth()->logout();
        $this->postJson('/api/apply', [
            'store_name' => 'New Glow Store', 'business_type' => 'beauty_supply', 'ein' => '12-3456789',
            'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701',
            'name' => 'Nia Owner', 'email' => 'nia@example.com', 'password' => 'Store-Pass-2026', 'attest' => '1',
        ])->assertOk()->assertJsonPath('redirect', '/account');

        $user = $this->user('nia@example.com');
        $this->assertSame(CompanyStatus::Pending, $user->company->status);
        $this->assertFalse($user->canSeePrices());

        $this->assertSame(0, $user->company->documents()->count(), 'no certificate is asked for (ADR-028)');

        $application = AccountApplication::where('company_id', $user->company_id)->first();
        // The apply request signed Nia in; Sanctum ties a session to one password, so start a new one for the admin.
        $this->flushSession();
        $this->actingAs($this->user('admin@lumiere.test'))
            ->postJson("/api/admin/applications/{$application->id}/approve", ['checklist' => ['ein_matches' => true]])
            ->assertOk()->assertJsonPath('toast.type', 'success');

        $user->refresh()->markEmailAsVerified();
        $this->assertSame(CompanyStatus::Approved, $user->company->fresh()->status);
        $this->assertTrue($user->fresh()->canOrder());
        $this->assertFalse($user->company->fresh()->isTaxExempt(), 'only a certificate makes orders tax-free');
        $this->assertSame('active', $user->company->fresh()->customerStatus());
        Notification::assertSentTo($user, Notice::class, fn (Notice $n) => str_contains($n->subject, 'approved'));
    }

    public function test_zelle_order_from_checkout_to_delivery(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $address = $buyer->company->addresses()->first();
        $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('item_number', 'MX488'))->first();
        $reservedBefore = $variant->stock_reserved;

        $this->actingAs($buyer)->postJson('/api/checkout', [
            'address_id' => $address->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle',
        ])->assertOk()->assertJsonPath('redirect', fn (string $path) => str_ends_with($path, '/placed'));

        $order = Order::where('company_id', $buyer->company_id)->latest('id')->first();
        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertSame(31204, $order->total_cents, 'the example cart: $287.04 + $25 ground');
        $this->assertNotNull($order->hold_expires_at);
        $this->assertSame($reservedBefore + 6 * 12, $variant->fresh()->stock_reserved, '6 dozen');
        $this->assertSame(0, $buyer->cart->lines()->count(), 'the cart is emptied');

        $admin = $this->user('admin@lumiere.test');
        $payment = $order->payment;
        $this->actingAs($admin)->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'waiting', 'reference' => 'ZL-1'])->assertOk();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        $warehouse = $this->user('warehouse@lumiere.test');
        $this->actingAs($warehouse)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'paid'])->assertOk();
        $this->assertSame(OrderStatus::Packing, $order->fresh()->status);

        // Shipping needs a tracking number.
        $this->actingAs($warehouse)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'packing'])->assertJsonPath('toast.type', 'error');
        $this->assertSame(OrderStatus::Packing, $order->fresh()->status);

        $onHand = $variant->fresh()->stock_on_hand;
        $this->actingAs($warehouse)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'packing', 'carrier' => 'UPS', 'tracking' => '1Z999'])->assertOk();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame($onHand - 72, $variant->fresh()->stock_on_hand, 'stock leaves the shelf when shipped');

        $this->actingAs($warehouse)->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'shipped'])->assertOk();
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        Notification::assertSentTo($buyer, Notice::class, fn (Notice $n) => str_contains($n->subject, 'shipped'));
    }

    public function test_expired_holds_release_stock_and_can_be_extended(): void
    {
        $order = Order::where('number', 'LW-10474')->first();
        $variant = $order->reservations()->first()->variant;
        $reserved = $variant->stock_reserved;

        $this->travelTo($order->hold_expires_at->addMinute());
        $this->artisan('orders:process-holds')->assertSuccessful();

        $this->assertNotNull($order->fresh()->hold_expired_at);
        $this->assertLessThan($reserved, $variant->fresh()->stock_reserved);

        $this->actingAs($this->user('admin@lumiere.test'))->postJson("/api/admin/orders/{$order->number}/extend-hold")->assertOk();
        $this->assertNull($order->fresh()->hold_expired_at);
        $this->assertSame($reserved, $variant->fresh()->stock_reserved);
    }

    public function test_cancelling_releases_stock(): void
    {
        $order = Order::where('number', 'LW-10466')->first();
        $variant = $order->reservations()->first()->variant;
        $reserved = $variant->stock_reserved;

        $this->actingAs($this->user('admin@lumiere.test'))->postJson("/api/admin/orders/{$order->number}/cancel", ['reason' => 'Store asked'])->assertOk();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame($reserved - 720, $variant->fresh()->stock_reserved);
    }

    public function test_reorder_adds_lines_at_todays_prices(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $buyer->cart->lines()->delete();

        $this->actingAs($buyer)->postJson('/api/account/orders/LW-10431/reorder')->assertOk()->assertJsonPath('redirect', '/cart');
        $this->assertSame(3, $buyer->cart->lines()->count());
    }

    public function test_older_orders_with_a_mixed_carton_still_work(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $buyer->cart->lines()->delete();
        $order = Order::where('number', 'LW-10431')->first();
        $gloss = ProductVariant::whereHas('product', fn ($q) => $q->where('item_number', 'MX488'))->first();
        $line = $order->lines()->create(['kind' => 'mixed', 'product_name' => 'Mixed carton · Lip gloss', 'unit_label' => '24 pcs · 4 products', 'quantity' => 2, 'base_qty_per_unit' => 24, 'unit_price_cents' => 4800, 'line_regular_cents' => 9600, 'line_total_cents' => 9600, 'sort' => 9]);
        $line->items()->create(['product_id' => $gloss->product_id, 'variant_id' => $gloss->id, 'product_name' => 'MX488', 'variant_name' => 'Default', 'quantity' => 6]);

        $reserved = $gloss->stock_reserved;
        app(Stock::class)->rereserve($order->fresh());
        $this->assertSame($reserved + 12, $gloss->fresh()->stock_reserved, '6 pieces in each of 2 cartons');

        $this->actingAs($buyer)->getJson('/api/account/orders/LW-10431')->assertOk()->assertJsonFragment(['name' => 'Mixed carton · Lip gloss']);
        $this->actingAs($this->user('admin@lumiere.test'))->get('/admin/orders/LW-10431/packing-slip')->assertOk();

        $toast = $this->actingAs($buyer)->postJson('/api/account/orders/LW-10431/reorder')->assertOk()->json('toast.message');
        $this->assertStringContainsString('Mixed carton · Lip gloss is no longer sold', $toast);
        $this->assertSame(3, $buyer->cart->lines()->count(), 'the other lines are copied');
    }

    public function test_card_adjust_endpoint_steps_quantities(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $product = Product::with('sellingUnits')->where('item_number', '486')->first();
        $unit = $product->unit(SellingUnitType::Single);

        $this->actingAs($buyer)->postJson('/api/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => 12])->assertOk()->assertJsonPath('cartQty.'.$product->id.':'.$unit->id, 12);
        $this->actingAs($buyer)->postJson('/api/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => 12])->assertOk()->assertJsonPath('cartQty.'.$product->id.':'.$unit->id, 24);
        $line = app(CartService::class)->cartFor($buyer)->lines()->where('product_id', $product->id)->first();
        $this->assertSame(24, $line->quantity);

        $this->actingAs($buyer)->postJson('/api/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => -24]);
        $this->assertNull($line->fresh());
    }
}
