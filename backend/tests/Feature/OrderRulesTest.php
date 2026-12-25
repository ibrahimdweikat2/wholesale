<?php

namespace Tests\Feature;

use App\Domain\Pricing\Shipping;
use App\Enums\SellingUnitType;
use App\Enums\ShippingMethod;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Mailer;
use App\Notifications\Notice;
use App\Services\CartService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The smallest order and free shipping can each be switched on and off (docs/05 §5, ADR-039). */
class OrderRulesTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Notification::fake(); // forget the emails of the seeded orders
        $this->buyer = $this->user('buyer@lumiere.test');
        $this->fillCart(2); // $48.00
    }

    public function test_without_a_minimum_a_small_order_goes_through(): void
    {
        $this->actingAs($this->buyer);
        $this->getJson('/api/session')->assertOk()->assertJsonPath('store.minimum', 0)->assertJsonPath('store.freeShipping', 50000);
        $this->getJson('/api/cart')->assertOk()->assertJsonPath('summary.ready', true)->assertJsonPath('summary.minimum', 0);
        $this->getJson('/api/checkout')->assertOk()->assertJsonMissingPath('redirect');
        $this->checkout()->assertOk()->assertJsonPath('redirect', fn (string $path) => str_ends_with($path, '/placed'));

        $this->assertSame(4800, $this->lastOrder()->subtotal_cents);
    }

    public function test_an_empty_cart_is_still_refused_without_a_minimum(): void
    {
        $this->clearCart();
        $this->actingAs($this->buyer);
        $orders = Order::count();

        $this->getJson('/api/checkout')->assertJsonPath('redirect', '/cart');
        $this->checkout();
        $this->assertSame($orders, Order::count());
    }

    public function test_with_the_minimum_on_a_small_order_is_refused_everywhere(): void
    {
        Settings::set('order_rules', ['minimum_enabled' => true]);
        $this->actingAs($this->buyer);
        $orders = Order::count();

        $this->getJson('/api/session')->assertJsonPath('store.minimum', 25000);
        $this->getJson('/api/cart')->assertJsonPath('summary.ready', false)->assertJsonPath('summary.minimum', 25000);
        $this->getJson('/api/checkout')->assertJsonPath('redirect', '/cart');
        // Straight to the API, past the closed button.
        $this->assertStringContainsString('Add $202.00 more to check out.', (string) $this->checkout()->getContent());
        $this->assertSame($orders, Order::count());

        $this->fillCart(11); // $264.00, one of them free: $240.00
        $this->getJson('/api/cart')->assertJsonPath('summary.ready', false);
        $this->fillCart(13); // two free: $264.00
        $this->getJson('/api/cart')->assertJsonPath('summary.ready', true);
        $this->checkout()->assertOk();
        $this->assertSame($orders + 1, Order::count());
    }

    public function test_with_free_shipping_off_every_order_pays_for_ground(): void
    {
        $this->fillCart(30); // $600.00
        $this->actingAs($this->buyer)->getJson('/api/cart')->assertJsonPath('summary.shipping', 'Free')->assertJsonPath('summary.freeShipping', 50000);

        Settings::set('order_rules', ['free_shipping_enabled' => false]);
        $this->assertSame([2500, 0], [Shipping::cost(ShippingMethod::Ground, 9000000), Shipping::cost(ShippingMethod::Pickup, 9000000)]);
        $this->getJson('/api/session')->assertJsonPath('store.freeShipping', 0);
        $this->getJson('/api/cart')->assertJsonPath('summary.shipping', '$25.00')->assertJsonPath('summary.freeShipping', 0);
        $this->getJson('/api/checkout')->assertOk()->assertJsonPath('delivery.0.price', '$25.00');
        $this->checkout()->assertOk();
        $this->assertSame(2500, $this->lastOrder()->shipping_cents);
    }

    public function test_an_old_free_delivery_does_not_name_an_amount_once_the_rule_is_off(): void
    {
        $order = new Order(['shipping_method' => ShippingMethod::Ground, 'shipping_cents' => 0, 'subtotal_cents' => 60000]);
        $this->assertSame('Ground · free over $500.00', $order->shippingDescription());

        Settings::set('order_rules', ['free_shipping_enabled' => false]);
        $this->assertSame('Ground · free', $order->shippingDescription());
    }

    /** @return array<string, array{bool, bool, string|null}> */
    public static function switches(): array
    {
        return [
            'both on' => [true, true, 'Minimum order $250.00 · free shipping over $500.00.'],
            'only the minimum' => [true, false, 'Minimum order $250.00.'],
            'only free shipping' => [false, true, 'Free shipping over $500.00.'],
            'both off' => [false, false, null],
        ];
    }

    #[DataProvider('switches')]
    public function test_the_welcome_email_names_only_the_rules_that_are_on(bool $minimum, bool $free, ?string $line): void
    {
        Settings::set('order_rules', ['minimum_enabled' => $minimum, 'free_shipping_enabled' => $free]);
        Mailer::applicationApproved($this->buyer->company);

        Notification::assertSentTo($this->buyer->company->owner, Notice::class, fn (Notice $n) => array_slice($n->lines, 1) === ($line === null ? [] : [$line]));
    }

    public function test_the_switches_are_saved_and_a_rule_that_is_off_keeps_its_amount(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $page = $this->getJson('/api/admin/settings')->assertOk()
            ->assertJsonPath('settings.order_rules.minimum_enabled', false)->assertJsonPath('settings.order_rules.free_shipping_enabled', true)->json();
        $save = fn (array $rules) => $this->putJson('/api/admin/settings', array_replace_recursive($page['settings'], ['order_rules' => $rules]));
        $rules = fn () => array_values(array_intersect_key(Settings::group('order_rules'), array_flip(['minimum_enabled', 'minimum_cents', 'free_shipping_enabled', 'free_shipping_cents'])));

        $save(['minimum_enabled' => true, 'minimum_cents' => 30000, 'free_shipping_cents' => 80000])->assertOk();
        $this->assertSame([true, 30000, true, 80000], $rules());

        // Off: whatever is in the hidden box does not matter, and the amount waits for the next time.
        $save(['minimum_enabled' => false, 'minimum_cents' => null, 'free_shipping_enabled' => false, 'free_shipping_cents' => null])->assertOk();
        $this->assertSame([false, 30000, false, 80000], $rules());

        // On: it needs an amount, and a minimum of nothing is not a minimum.
        foreach ([null, 0] as $amount) {
            $save(['minimum_enabled' => true, 'minimum_cents' => $amount])->assertJsonPath('errors', fn (array $e) => $e['order_rules.minimum_cents'][0] === 'Write an amount, for example 250.00.');
        }
        $save(['free_shipping_enabled' => true, 'free_shipping_cents' => null])->assertJsonPath('errors', fn (array $e) => $e['order_rules.free_shipping_cents'][0] === 'Write an amount, for example 250.00.');
        $this->assertSame([false, 30000, false, 80000], $rules());
    }

    private function clearCart(): void
    {
        Cart::where('user_id', $this->buyer->id)->firstOrFail()->lines()->delete();
        $this->buyer->unsetRelation('cart');
    }

    /** Only so many dozen of MX488, at $24.00 with every 6th free. */
    private function fillCart(int $dozens): void
    {
        $this->clearCart();
        $gloss = Product::with(['variants', 'sellingUnits', 'category'])->where('item_number', 'MX488')->firstOrFail();
        $gloss->variants[0]->update(['stock_on_hand' => 6000]);
        app(CartService::class)->addLine($this->buyer, $gloss, $gloss->unit(SellingUnitType::Single), [$gloss->variants[0]->id => $dozens]);
    }

    private function checkout(): mixed
    {
        return $this->actingAs($this->buyer)->postJson('/api/checkout', [
            'address_id' => $this->buyer->company->addresses()->firstOrFail()->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle',
        ]);
    }

    private function lastOrder(): Order
    {
        return Order::where('company_id', $this->buyer->company_id)->latest('id')->firstOrFail();
    }
}
