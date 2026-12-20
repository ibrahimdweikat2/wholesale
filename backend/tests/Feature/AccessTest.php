<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\TeamInvitation;
use App\Notifications\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Price gating, role access and a smoke test of every API screen per role (docs/09 §3). */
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
        $endpoints = ['/api/home', '/api/catalog', '/api/catalog/hair-beads', '/api/products/'.$slug, '/api/sales', '/api/session'];

        foreach ([null, 'rose@lumiere.test'] as $who) {
            if ($who) {
                $this->actingAs($this->user($who));
            }
            foreach ($endpoints as $url) {
                $data = $this->getJson($url)->assertOk()->json();
                $this->assertFalse($this->containsPrice($data), "Prices leaked on $url for ".($who ?? 'guest'));
            }
        }
    }

    public function test_approved_buyers_see_prices(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $slug = Product::where('item_number', '321')->value('slug');
        $data = $this->getJson('/api/products/'.$slug)->assertOk()->json();

        $this->assertTrue($this->containsPrice($data));
        $this->assertSame(100, $data['product']['units'][0]['price']);
        $this->assertSame(80, $data['product']['units'][0]['effective']);
    }

    public function test_the_session_describes_the_signed_in_user(): void
    {
        $this->getJson('/api/session')->assertOk()
            ->assertJsonPath('auth.user', null)
            ->assertJsonPath('can.seePrices', false)
            ->assertJsonPath('cartCount', 0);

        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->getJson('/api/session')->assertOk()
            ->assertJsonPath('auth.user.email', 'buyer@lumiere.test')
            ->assertJsonPath('can.order', true)
            ->assertJsonStructure(['name', 'theme' => ['key', 'vars'], 'store' => ['minimum', 'freeShipping'], 'cartQty']);
    }

    public function test_every_buyer_screen_loads(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $order = Order::where('number', 'LW-10482')->first();
        $endpoints = [
            '/api/home' => 'bestSellers', '/api/catalog' => 'products', '/api/sales' => null, '/api/cart' => 'lines',
            '/api/checkout' => null, '/api/account/orders' => null, '/api/account/orders/'.$order->number => null,
            '/api/account/addresses' => null, '/api/account/documents' => null, '/api/account/team' => null,
            '/api/orders/'.$order->number.'/placed' => null, '/api/settings/profile' => null,
        ];
        foreach ($endpoints as $url => $key) {
            $response = $this->getJson($url)->assertOk();
            if ($key) {
                $response->assertJsonStructure([$key]);
            }
        }
        $this->getJson('/api/products/'.Product::where('item_number', 'AF-9PM-100')->value('slug'))->assertOk();
    }

    #[TestWith(['owner@lumiere.test'])]
    #[TestWith(['admin@lumiere.test'])]
    public function test_every_admin_screen_loads_for_full_admins(string $email): void
    {
        $this->actingAs($this->user($email));
        $product = Product::first();
        $endpoints = [
            '/api/admin/overview', '/api/admin/counts', '/api/admin/orders', '/api/admin/orders?selected=LW-10482',
            '/api/admin/applications', '/api/admin/payments', '/api/admin/payments?tab=card',
            '/api/admin/customers', '/api/admin/settings',
            '/api/admin/products', '/api/admin/products/create', "/api/admin/products/{$product->id}/edit",
            '/api/admin/categories', '/api/admin/brands', '/api/admin/offers', '/api/admin/top-bar',
        ];
        foreach ($endpoints as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->get('/admin/orders/LW-10482/packing-slip')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_role_boundaries(): void
    {
        // Guests must sign in.
        $this->getJson('/api/cart')->assertUnauthorized();
        $this->getJson('/api/admin/overview')->assertUnauthorized();

        // Pending buyers cannot order: the app is sent to their account page.
        $this->actingAs($this->user('rose@lumiere.test'));
        $this->getJson('/api/cart')->assertForbidden()->assertJsonPath('redirect', '/account');
        $this->postJson('/api/cart/lines', [])->assertForbidden()->assertJsonPath('redirect', null)->assertJsonPath('toast.type', 'error');
        $this->getJson('/api/account')->assertOk()->assertJsonPath('status', 'pending');
        $this->getJson('/api/admin/overview')->assertForbidden();

        // On-hold buyers see prices but cannot order.
        $this->actingAs($this->user('twist@lumiere.test'));
        $this->getJson('/api/cart')->assertForbidden()->assertJsonPath('redirect', '/account');

        // Approved buyers opening their account page go to their orders.
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->getJson('/api/account')->assertOk()->assertJsonPath('redirect', '/account/orders');

        // A buyer cannot see another store's order.
        $this->getJson('/api/account/orders/LW-10481')->assertNotFound();

        // Signed-in users cannot open the apply screen.
        $this->getJson('/api/apply')->assertStatus(409)->assertJsonPath('redirect', '/account');

        // Packing-only staff reach fulfilment only.
        $this->actingAs($this->user('warehouse@lumiere.test'));
        $this->getJson('/api/admin/orders')->assertOk();
        $this->getJson('/api/admin/overview')->assertForbidden()->assertJsonPath('redirect', '/admin/orders');
        $this->postJson('/api/admin/payments/'.Payment::value('id').'/advance')->assertForbidden();
        $this->getJson('/api/admin/products')->assertForbidden()->assertJsonPath('redirect', '/admin/orders');
        $this->putJson('/api/admin/appearance', ['palette' => 'ink_rose'])->assertForbidden();
        $this->postJson('/api/admin/team/invitations', ['name' => 'New', 'email' => 'new@lumiere.test', 'role' => 'admin'])->assertForbidden();

        // Staff do not use buyer screens.
        $this->getJson('/api/account/orders')->assertForbidden()->assertJsonPath('redirect', '/admin');
    }

    public function test_admins_edit_store_content_but_not_the_appearance(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));

        $theme = $this->getJson('/api/session')->json('theme.key');
        $this->getJson('/api/admin/appearance')->assertForbidden();
        $this->putJson('/api/admin/appearance', ['palette' => 'ink_rose'])->assertForbidden();
        $this->getJson('/api/session')->assertJsonPath('theme.key', $theme);

        $product = Product::first();
        $this->deleteJson("/api/admin/products/{$product->id}")->assertOk();
        $this->assertSame(ProductStatus::Archived, $product->fresh()->status);
    }

    public function test_admins_manage_the_team_but_never_the_super_admin_role(): void
    {
        $owner = $this->user('owner@lumiere.test');
        $warehouse = $this->user('warehouse@lumiere.test');
        $this->actingAs($this->user('admin@lumiere.test'));

        $team = collect($this->getJson('/api/admin/settings')->assertOk()->json('team'))->pluck('canManage', 'email');
        $this->assertFalse($team['admin@lumiere.test']);
        $this->assertTrue($team['warehouse@lumiere.test']);

        $this->postJson('/api/admin/team/invitations', ['name' => 'New', 'email' => 'new@lumiere.test', 'role' => 'admin'])->assertOk();
        $this->assertTrue(TeamInvitation::where('email', 'new@lumiere.test')->exists());
        $this->patchJson("/api/admin/team/{$warehouse->id}", ['role' => 'admin'])->assertOk();
        $this->assertTrue($warehouse->fresh()->isFullAdmin());

        // Not by invitation, not by promotion, and the owner's own account is out of reach.
        $this->postJson('/api/admin/team/invitations', ['name' => 'Boss', 'email' => 'boss@lumiere.test', 'role' => 'super_admin'])->assertJsonValidationErrorFor('role');
        $this->patchJson("/api/admin/team/{$warehouse->id}", ['role' => 'super_admin'])->assertJsonValidationErrorFor('role');
        $this->patchJson("/api/admin/team/{$owner->id}", ['role' => 'admin'])->assertNotFound();
        $this->patchJson("/api/admin/team/{$owner->id}", ['role' => 'remove'])->assertNotFound();
        $this->assertTrue($owner->fresh()->isSuperAdmin());

        // The super admin still can.
        $this->actingAs($owner);
        $this->patchJson("/api/admin/team/{$warehouse->id}", ['role' => 'super_admin'])->assertOk();
        $this->assertTrue($warehouse->fresh()->isSuperAdmin());
    }

    /** An admin is not told that there is a super admin (ADR-032). */
    public function test_admins_and_the_packing_team_never_see_the_super_admin(): void
    {
        $owner = $this->user('owner@lumiere.test');
        $owner->update(['name' => 'Olivia Boss']);
        config(['app.debug' => false]); // as on a server: no stack traces
        $this->actingAs($owner);
        $this->postJson('/api/admin/team/invitations', ['name' => 'Second', 'email' => 'second@lumiere.test', 'role' => 'super_admin'])->assertOk();
        $this->postJson('/api/admin/team/invitations', ['name' => 'New', 'email' => 'new@lumiere.test', 'role' => 'admin'])->assertOk();
        Notification::assertSentOnDemand(Notice::class, fn (Notice $n, array $channels, object $to) => $to->routes['mail'] === 'new@lumiere.test' && $n->lines === ['You are invited to join AMANA.']);
        $this->postJson('/api/admin/orders/LW-10482/transition', ['expected_status' => 'awaiting_payment'])->assertOk();
        $this->assertStringContainsString('Marked paid by Olivia Boss', (string) $this->getJson('/api/admin/orders?selected=LW-10482')->getContent());
        $this->assertEqualsCanonicalizing(['owner@lumiere.test', 'admin@lumiere.test', 'warehouse@lumiere.test'], array_column($this->getJson('/api/admin/settings')->json('team'), 'email'));

        foreach (['admin@lumiere.test', 'warehouse@lumiere.test'] as $email) {
            $this->actingAs($this->user($email));
            foreach (['/api/session', '/api/admin/settings', '/api/admin/overview', '/api/admin/orders?selected=LW-10482', '/api/admin/payments', '/api/admin/applications?tab=approved', '/api/admin/customers', '/api/admin/visitors', '/api/admin/appearance'] as $path) {
                $json = (string) $this->getJson($path)->getContent();
                foreach (['Olivia Boss', 'owner@lumiere.test', 'second@lumiere.test', 'super_admin', 'superAdmin', 'SuperAdmin', 'Super admin'] as $trace) {
                    $this->assertStringNotContainsString($trace, $json, $email.' '.$path);
                }
            }
        }
        $this->getJson('/api/admin/orders?selected=LW-10482')->assertJsonPath('selected.events.1.note', 'Marked paid');
        $this->actingAs($this->user('admin@lumiere.test'));
        $this->assertSame(['new@lumiere.test'], array_column($this->getJson('/api/admin/settings')->json('invites'), 'email'));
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
