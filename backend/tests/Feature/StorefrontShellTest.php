<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** What the header, the menu, the Brands page, Quick order and the Zelle button need (docs/06). */
class StorefrontShellTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->seedEverything();
    }

    public function test_the_session_lists_the_categories_with_photos_and_counts(): void
    {
        $session = $this->getJson('/api/session')->assertOk();
        $beads = collect($session->json('categories'))->firstWhere('slug', 'hair-beads');

        $this->assertSame(Product::active()->whereRelation('category', 'slug', 'hair-beads')->count(), $beads['count']);
        $this->assertNotEmpty($beads['images']);
        $this->assertSame(Product::active()->count(), $session->json('productCount'));
        $this->assertNull($session->json('cartTotal'));
    }

    public function test_a_category_counts_the_groups_inside_it_and_an_empty_one_is_left_out(): void
    {
        $beads = Category::where('slug', 'hair-beads')->firstOrFail();
        $count = Product::active()->where('category_id', $beads->id)->count();
        $group = Category::create(['name' => 'Wood beads', 'slug' => 'wood-beads', 'parent_id' => $beads->id, 'tile_color' => $beads->tile_color, 'dozen_mode' => $beads->dozen_mode, 'is_active' => true]);
        $beads->update(['cover_path' => null]);
        Product::active()->where('category_id', $beads->id)->update(['category_id' => $group->id]);
        Category::create(['name' => 'Nothing yet', 'slug' => 'nothing-yet', 'tile_color' => $beads->tile_color, 'dozen_mode' => 'off', 'is_active' => true]);

        $menu = collect($this->getJson('/api/session')->assertOk()->json('categories'))->keyBy('slug');
        $this->assertSame($count, $menu['hair-beads']['count']);
        $this->assertNotEmpty($menu['hair-beads']['images']);
        $this->assertFalse($menu->has('nothing-yet'));

        $tabs = collect($this->getJson('/api/catalog')->assertOk()->json('tabs'))->pluck('count', 'slug');
        $this->assertSame($count, $tabs['hair-beads']);
        $this->assertFalse($tabs->has('nothing-yet'));
    }

    public function test_placeholders_are_not_shown_as_contact_details(): void
    {
        $this->getJson('/api/session')->assertJsonPath('store.phone', null)->assertJsonPath('store.email', null);

        Settings::set('store', ['support_phone' => '(555) 010-0199']);
        $this->getJson('/api/session')->assertJsonPath('store.phone', '(555) 010-0199');
    }

    public function test_only_a_store_that_can_order_gets_a_cart_total(): void
    {
        $this->actingAs($this->user('rose@lumiere.test'));
        $this->getJson('/api/session')->assertJsonPath('cartTotal', null);

        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->assertIsInt($this->getJson('/api/session')->json('cartTotal'));
        $this->assertSame($this->getJson('/api/cart')->json('summary.subtotalCents'), $this->getJson('/api/session')->json('cartTotal'));
    }

    public function test_brands_are_listed_from_a_to_z_without_hidden_products(): void
    {
        $names = $this->getJson('/api/brands')->assertOk()->json('brands.*.name');
        $sorted = $names;
        natcasesort($sorted);
        $this->assertSame(array_values($sorted), $names);

        Product::whereRelation('brand', 'name', $names[0])->update(['status' => 'archived']);
        $this->assertNotContains($names[0], $this->getJson('/api/brands')->json('brands.*.name'));
    }

    public function test_the_home_page_shows_the_same_brands_with_their_logo_or_a_product_photo(): void
    {
        $brand = Brand::where('name', 'Kayali')->firstOrFail();
        $tile = fn () => collect($this->getJson('/api/home')->assertOk()->json('brands'))->firstWhere('id', $brand->id);

        $this->assertSame($this->getJson('/api/brands')->json('brands.*.name'), $this->getJson('/api/home')->json('brands.*.name'));
        $this->assertFalse($tile()['isLogo']);
        $this->assertNotNull($tile()['image']);

        $brand->update(['logo_path' => 'brands/kayali.webp']);
        $this->assertTrue($tile()['isLogo']);
        $this->assertStringEndsWith('brands/kayali.webp', $tile()['image']);

        Product::where('brand_id', $brand->id)->update(['status' => 'draft']);
        $this->assertNull($tile());
    }

    public function test_quick_order_shows_the_products_before_it_adds_them(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $before = $this->getJson('/api/cart')->json('lines');

        $beads = $this->postJson('/api/cart/quick-order/check', ['lines' => "238, 4\n238, 48 packs"])->assertOk()->json('items');
        $this->assertSame([[4, 'dozen'], [4, 'dozen']], array_map(fn ($i) => [$i['quantity'], $i['word']], $beads), 'a number alone counts dozens');
        $items = $this->postJson('/api/cart/quick-order/check', ['lines' => "MX488, 6 dozen\nMX48, 2"])->assertOk()->json('items');

        $this->assertTrue($items[0]['ok']);
        $this->assertSame([6, 'dozen', 1], [$items[0]['quantity'], $items[0]['word'], $items[0]['free']]);
        $this->assertLessThan($items[0]['regularCents'], $items[0]['totalCents']);
        $this->assertFalse($items[1]['ok']);
        $this->assertContains('MX488', array_column($items[1]['similar'], 'itemNumber'));
        $this->assertSame($before, $this->getJson('/api/cart')->json('lines'));

        $this->actingAs($this->user('rose@lumiere.test'));
        $this->postJson('/api/cart/quick-order/check', ['lines' => 'MX488, 6'])->assertForbidden();
    }

    public function test_a_store_can_say_it_sent_the_zelle_payment(): void
    {
        $order = Order::whereHas('payment', fn ($q) => $q->where('method', PaymentMethod::Zelle)->where('status', PaymentStatus::Waiting))
            ->where('status', 'awaiting_payment')->with('company')->firstOrFail();
        $buyer = $order->company->users()->firstOrFail();

        $this->actingAs($this->user('party@lumiere.test'));
        $this->postJson("/api/account/orders/{$order->number}/sent")->assertNotFound();

        $this->actingAs($buyer);
        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('pay.canSaySent', true);
        $this->postJson("/api/account/orders/{$order->number}/sent")->assertOk();
        $this->postJson("/api/account/orders/{$order->number}/sent")->assertOk(); // pressed twice
        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('pay.canSaySent', false)->assertJsonPath('pay.sentOn', 'Sunday, December 20');

        // Only the admin's confirmation makes it paid.
        $this->assertSame(PaymentStatus::Waiting, $order->payment()->firstOrFail()->status);
        $this->actingAs($this->user('admin@lumiere.test'));
        $this->assertContains('Dec 20', array_column($this->getJson('/api/admin/payments')->json('open'), 'sentOn'));
    }
}
