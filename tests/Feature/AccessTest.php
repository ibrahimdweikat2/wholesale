<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Price gating, role access and a smoke test of every page per role (docs/09 §3). */
class AccessTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
    }

    /** @param array<mixed> $data */
    private function containsPrice(array $data): bool
    {
        foreach ($data as $key => $value) {
            if (in_array($key, ['price', 'effective', 'was', 'salePrice', 'piecePrice'], true) && $value !== null) {
                return true;
            }
            if (is_array($value) && $this->containsPrice($value)) {
                return true;
            }
        }

        return false;
    }

    public function test_guests_and_pending_buyers_never_receive_prices(): void
    {
        $slug = Product::where('item_number', '321')->value('slug');
        $pages = ['/', '/catalog', '/catalog/hair-beads', '/products/'.$slug, '/sales'];

        foreach ([null, 'rose@lumiere.test'] as $who) {
            if ($who) {
                $this->actingAs($this->user($who));
            }
            foreach ($pages as $url) {
                $response = $this->get($url)->assertOk();
                $props = $response->viewData('page')['props'];
                $this->assertFalse($this->containsPrice($props), "Prices leaked on $url for ".($who ?? 'guest'));
            }
        }
    }

    public function test_approved_buyers_see_prices(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $slug = Product::where('item_number', '321')->value('slug');
        $props = $this->get('/products/'.$slug)->assertOk()->viewData('page')['props'];

        $this->assertTrue($this->containsPrice($props));
        $this->assertSame(100, $props['product']['units'][0]['price']);
        $this->assertSame(80, $props['product']['units'][0]['effective']);
    }

    public function test_every_buyer_page_renders(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $order = Order::where('number', 'LW-10482')->first();
        $pages = [
            '/' => 'storefront/home', '/catalog' => 'storefront/catalog', '/sales' => 'storefront/sales', '/cart' => 'cart/show',
            '/checkout' => 'checkout/show', '/account/orders' => 'account/orders/index', '/account/orders/'.$order->number => 'account/orders/show',
            '/account/addresses' => 'account/addresses', '/account/documents' => 'account/documents', '/account/team' => 'account/team',
            '/orders/'.$order->number.'/placed' => 'checkout/confirmation', '/settings/profile' => 'settings/profile',
        ];
        foreach ($pages as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component, false));
        }
        $this->get('/products/'.Product::where('item_number', 'AF-9PM-100')->value('slug'))->assertOk();
    }

    public function test_every_admin_page_renders_for_the_super_admin(): void
    {
        $this->actingAs($this->user('owner@lumiere.test'));
        $product = Product::first();
        $pages = [
            '/admin' => 'admin/overview', '/admin/orders' => 'admin/orders', '/admin/orders?selected=LW-10482' => 'admin/orders',
            '/admin/applications' => 'admin/applications', '/admin/payments' => 'admin/payments', '/admin/payments?tab=card' => 'admin/payments',
            '/admin/mixed-cartons' => 'admin/mixed-cartons', '/admin/customers' => 'admin/customers', '/admin/settings' => 'admin/settings',
            '/admin/products' => 'admin/products/index', '/admin/products/create' => 'admin/products/form', "/admin/products/{$product->id}/edit" => 'admin/products/form',
            '/admin/categories' => 'admin/categories', '/admin/brands' => 'admin/brands', '/admin/offers' => 'admin/offers', '/admin/top-bar' => 'admin/top-bar',
            '/admin/appearance' => 'admin/appearance',
        ];
        foreach ($pages as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component, false));
        }
        $this->get('/admin/orders/LW-10482/packing-slip')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_role_boundaries(): void
    {
        // Guests are sent to sign in.
        $this->get('/cart')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');

        // Pending buyers cannot order.
        $this->actingAs($this->user('rose@lumiere.test'));
        $this->get('/cart')->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('account/pending', false));
        $this->get('/admin')->assertForbidden();

        // On-hold buyers see prices but cannot order.
        $this->actingAs($this->user('twist@lumiere.test'));
        $this->get('/cart')->assertRedirect('/account');

        // A buyer cannot see another store's order.
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->get('/account/orders/LW-10481')->assertNotFound();

        // Packing-only staff reach fulfilment only.
        $this->actingAs($this->user('warehouse@lumiere.test'));
        $this->get('/admin/orders')->assertOk();
        $this->get('/admin')->assertRedirect('/admin/orders');
        $this->post('/admin/payments/1/advance')->assertForbidden();
        $this->get('/admin/products')->assertRedirect('/admin/orders');

        // Admins cannot edit store content.
        $this->actingAs($this->user('admin@lumiere.test'));
        $this->get('/admin/applications')->assertOk();
        $this->get('/admin/products')->assertForbidden();
        $this->put('/admin/appearance', ['palette' => 'ink_rose'])->assertForbidden();
    }

    public function test_certificates_are_only_served_through_signed_urls(): void
    {
        $doc = $this->user('buyer@lumiere.test')->company->documents()->first();
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->get('/documents/'.$doc->id.'/file')->assertForbidden();
        $this->get($doc->signedUrl())->assertOk();

        $this->actingAs($this->user('glow@lumiere.test'));
        $this->get($doc->signedUrl())->assertForbidden();
    }
}
