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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->post('/apply', [
            'store_name' => 'New Glow Store', 'business_type' => 'beauty_supply', 'ein' => '12-3456789',
            'certificate' => UploadedFile::fake()->create('cert.pdf', 120, 'application/pdf'),
            'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701',
            'name' => 'Nia Owner', 'email' => 'nia@example.com', 'password' => 'password123', 'attest' => '1',
        ])->assertRedirect('/account');

        $user = $this->user('nia@example.com');
        $this->assertSame(CompanyStatus::Pending, $user->company->status);
        $this->assertFalse($user->canSeePrices());

        $application = AccountApplication::where('company_id', $user->company_id)->first();
        $this->actingAs($this->user('admin@lumiere.test'))
            ->post("/admin/applications/{$application->id}/approve", ['checklist' => ['ein_matches' => true], 'certificate_expires' => now()->addYear()->toDateString()])
            ->assertRedirect();

        $user->refresh()->markEmailAsVerified();
        $this->assertSame(CompanyStatus::Approved, $user->company->fresh()->status);
        $this->assertTrue($user->fresh()->canOrder());
        $this->assertTrue($user->company->fresh()->isTaxExempt());
        Notification::assertSentTo($user, Notice::class, fn (Notice $n) => str_contains($n->subject, 'approved'));
    }

    public function test_zelle_order_from_checkout_to_delivery(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $address = $buyer->company->addresses()->first();
        $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('item_number', 'MX488'))->first();
        $reservedBefore = $variant->stock_reserved;

        $this->actingAs($buyer)->post('/checkout', [
            'address_id' => $address->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle',
        ])->assertRedirect();

        $order = Order::where('company_id', $buyer->company_id)->latest('id')->first();
        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertSame(31204, $order->total_cents, 'the design cart: $287.04 + $25 ground');
        $this->assertNotNull($order->hold_expires_at);
        $this->assertSame($reservedBefore + 6 * 12 + 2 * 6, $variant->fresh()->stock_reserved, '6 displays of 12 + 6 pieces in each of 2 mixed cartons');
        $this->assertSame(0, $buyer->cart->lines()->count(), 'the cart is emptied');

        $admin = $this->user('admin@lumiere.test');
        $payment = $order->payment;
        $this->actingAs($admin)->post("/admin/payments/{$payment->id}/advance", ['reference' => 'ZL-1'])->assertRedirect();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        $warehouse = $this->user('warehouse@lumiere.test');
        $this->actingAs($warehouse)->post("/admin/orders/{$order->number}/transition")->assertRedirect();
        $this->assertSame(OrderStatus::Packing, $order->fresh()->status);

        // Shipping needs a tracking number.
        $this->actingAs($warehouse)->post("/admin/orders/{$order->number}/transition");
        $this->assertSame(OrderStatus::Packing, $order->fresh()->status);

        $onHand = $variant->fresh()->stock_on_hand;
        $this->actingAs($warehouse)->post("/admin/orders/{$order->number}/transition", ['carrier' => 'UPS', 'tracking' => '1Z999'])->assertRedirect();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame($onHand - 84, $variant->fresh()->stock_on_hand, 'stock leaves the shelf when shipped');

        $this->actingAs($warehouse)->post("/admin/orders/{$order->number}/transition")->assertRedirect();
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        Notification::assertSentTo($buyer, Notice::class, fn (Notice $n) => str_contains($n->subject, 'shipped'));
    }

    public function test_check_payments_go_mailed_received_cleared(): void
    {
        $order = Order::where('number', 'LW-10479')->first();
        $admin = $this->user('admin@lumiere.test');
        $payment = $order->payment;

        $this->actingAs($admin)->post("/admin/payments/{$payment->id}/advance", ['reference' => '1042']);
        $this->assertSame(PaymentStatus::Received, $payment->fresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);

        $this->actingAs($admin)->post("/admin/payments/{$payment->id}/advance");
        $this->assertSame(PaymentStatus::Cleared, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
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

        $this->actingAs($this->user('admin@lumiere.test'))->post("/admin/orders/{$order->number}/extend-hold")->assertRedirect();
        $this->assertNull($order->fresh()->hold_expired_at);
        $this->assertSame($reserved, $variant->fresh()->stock_reserved);
    }

    public function test_cancelling_releases_stock(): void
    {
        $order = Order::where('number', 'LW-10466')->first();
        $variant = $order->reservations()->first()->variant;
        $reserved = $variant->stock_reserved;

        $this->actingAs($this->user('admin@lumiere.test'))->post("/admin/orders/{$order->number}/cancel", ['reason' => 'Store asked'])->assertRedirect();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame($reserved - 720, $variant->fresh()->stock_reserved);
    }

    public function test_reorder_adds_lines_at_todays_prices(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $buyer->cart->lines()->delete();

        $this->actingAs($buyer)->post('/account/orders/LW-10431/reorder')->assertRedirect('/cart');
        $this->assertSame(3, $buyer->cart->lines()->count());
    }

    public function test_card_adjust_endpoint_steps_quantities(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $product = Product::with('sellingUnits')->where('item_number', '486')->first();
        $unit = $product->unit(SellingUnitType::Single);

        $this->actingAs($buyer)->post('/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => 6]);
        $this->actingAs($buyer)->post('/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => 6]);
        $line = app(CartService::class)->cartFor($buyer)->lines()->where('product_id', $product->id)->first();
        $this->assertSame(12, $line->quantity);

        $this->actingAs($buyer)->post('/cart/lines', ['product_id' => $product->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => -12]);
        $this->assertNull($line->fresh());
    }
}
