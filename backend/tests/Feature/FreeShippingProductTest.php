<?php

namespace Tests\Feature;

use App\Enums\ShippingMethod;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Products with free shipping: an order with nothing else pays no shipping and is not asked how to send it (docs/05 §5, ADR-040). */
class FreeShippingProductTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->buyer = $this->user('buyer@lumiere.test');
        Product::whereIn('item_number', ['MX488', 'MX4102'])->update(['ships_free' => true]);
    }

    public function test_an_order_with_only_free_shipping_products_pays_no_shipping_and_chooses_nothing(): void
    {
        $this->fillCart(['MX488' => 1, 'MX4102' => 1]);
        $this->actingAs($this->buyer);

        $this->getJson('/api/cart')->assertOk()
            ->assertJsonPath('summary.shipping', 'Free')->assertJsonPath('summary.shipsFree', true)
            ->assertJsonPath('summary.shippingNote', 'All your products ship free, in 3 to 5 business days')
            ->assertJsonPath('summary.express', null)->assertJsonPath('summary.total', '$48.00')
            ->assertJsonPath('lines.0.shipsFree', true);
        $this->getJson('/api/session')->assertJsonPath('cartShipsFree', true);
        $this->getJson('/api/checkout')->assertOk()->assertJsonPath('delivery', []);
        $this->checkout('ground')->assertOk();

        $order = $this->lastOrder();
        $this->assertSame([ShippingMethod::Ground, 0, 4800], [$order->shipping_method, $order->shipping_cents, $order->subtotal_cents + $order->shipping_cents]);
        $this->assertSame('Ground · free', $order->shippingDescription(), 'not because of its amount');
    }

    public function test_another_way_of_sending_that_is_sent_along_does_not_count(): void
    {
        foreach (['express', 'pickup'] as $method) {
            $this->fillCart(['MX488' => 1]);
            $this->checkout($method)->assertOk();
            $order = $this->lastOrder();
            $this->assertSame([ShippingMethod::Ground, 0], [$order->shipping_method, $order->shipping_cents]);
            $this->assertArrayHasKey('line1', $order->ship_to);
        }
        // It still has to go somewhere.
        $this->fillCart(['MX488' => 1]);
        $this->checkout('pickup', ['address_id' => null])->assertJsonPath('errors.checkout.0', 'Choose an address to ship to.');
    }

    public function test_one_other_product_brings_normal_shipping_back(): void
    {
        $this->fillCart(['MX488' => 1, 'MX471' => 1]);
        $this->actingAs($this->buyer);

        $this->getJson('/api/cart')->assertOk()
            ->assertJsonPath('summary.shipping', '$25.00')->assertJsonPath('summary.shipsFree', false)
            ->assertJsonPath('summary.shippingNote', 'For the products without free shipping')->assertJsonPath('summary.express', '$45.00');
        $this->getJson('/api/session')->assertJsonPath('cartShipsFree', false);
        $this->getJson('/api/checkout')->assertOk()->assertJsonCount(3, 'delivery')->assertJsonPath('delivery.0.price', '$25.00');
        $this->checkout('express')->assertOk();
        $this->assertSame([ShippingMethod::Express, 4500], [$this->lastOrder()->shipping_method, $this->lastOrder()->shipping_cents]);
    }

    public function test_a_normal_cart_has_no_note_and_an_empty_one_does_not_ship_free(): void
    {
        $this->fillCart(['MX471' => 1]);
        $this->actingAs($this->buyer)->getJson('/api/cart')->assertJsonPath('summary.shippingNote', null)->assertJsonPath('summary.shipping', '$25.00');
        // Large enough for free shipping by its amount: no reason to talk about the products.
        $this->fillCart(['MX488' => 1, 'MX471' => 30]);
        $this->getJson('/api/cart')->assertJsonPath('summary.shipping', 'Free')->assertJsonPath('summary.shippingNote', null)->assertJsonPath('summary.shipsFree', false);
        $this->fillCart([]);
        $this->getJson('/api/session')->assertJsonPath('cartShipsFree', false);
    }

    public function test_it_works_without_the_free_shipping_rule_and_does_not_open_the_smallest_order(): void
    {
        Settings::set('order_rules', ['free_shipping_enabled' => false, 'minimum_enabled' => true]);
        $this->fillCart(['MX488' => 1]);
        $this->actingAs($this->buyer)->getJson('/api/cart')->assertJsonPath('summary.shipping', 'Free')->assertJsonPath('summary.ready', false);
        $this->checkout('ground')->assertJsonPath('errors.checkout.0', 'Add $226.00 more to check out.');
    }

    public function test_the_product_form_saves_the_option_and_the_store_shows_it(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $product = Product::where('item_number', 'MX471')->firstOrFail();
        $page = $this->getJson("/api/admin/products/{$product->id}/edit")->assertOk()->assertJsonPath('product.ships_free', false)->json();
        $form = [
            ...collect($page['product'])->only(['name', 'item_number', 'brand_id', 'category_id', 'description', 'base_unit', 'status', 'ground_only', 'show_new', 'low_stock_threshold', 'variant_label', 'specs', 'packaging'])->all(),
            'units' => $page['units'],
            'variants' => array_map(fn (array $v) => $v + ['stock_was' => $v['stock']], $page['product']['variants']),
        ];

        $this->putJson("/api/admin/products/{$product->id}", ['ships_free' => true] + $form)->assertSuccessful();
        $this->getJson("/api/admin/products/{$product->id}/edit")->assertJsonPath('product.ships_free', true);
        $this->getJson('/api/catalog?q=MX471')->assertJsonPath('products.data.0.shipsFree', true);
        $this->getJson('/api/products/'.$product->slug)->assertJsonPath('product.shipsFree', true);

        $this->putJson("/api/admin/products/{$product->id}", ['ships_free' => false] + $form)->assertSuccessful();
        $this->assertFalse($product->fresh()->ships_free);

        // A new product, with the option on from the start.
        $new = ['ships_free' => true, 'item_number' => 'AW-FREE', 'variants' => [['name' => 'Default', 'stock' => 24]]] + $form;
        $this->postJson('/api/admin/products', $new)->assertSuccessful();
        $this->assertTrue(Product::where('item_number', 'AW-FREE')->firstOrFail()->ships_free);
    }

    /** @param array<string, int> $dozens item number → how many dozen */
    private function fillCart(array $dozens): void
    {
        Cart::where('user_id', $this->buyer->id)->firstOrFail()->lines()->delete();
        $this->buyer->unsetRelation('cart');
        foreach ($dozens as $item => $count) {
            $product = Product::with(['variants', 'sellingUnits', 'category'])->where('item_number', $item)->firstOrFail();
            $product->variants[0]->update(['stock_on_hand' => 6000]);
            app(CartService::class)->addLine($this->buyer, $product, $product->sellingUnits->firstWhere('is_enabled', true), [$product->variants[0]->id => $count]);
        }
    }

    /** @param array<string, mixed> $change */
    private function checkout(string $method, array $change = []): TestResponse
    {
        return $this->actingAs($this->buyer)->postJson('/api/checkout', $change + [
            'address_id' => $this->buyer->company->addresses()->firstOrFail()->id, 'shipping_method' => $method, 'payment_method' => 'zelle',
        ]);
    }

    private function lastOrder(): Order
    {
        return Order::where('company_id', $this->buyer->company_id)->latest('id')->firstOrFail();
    }
}
