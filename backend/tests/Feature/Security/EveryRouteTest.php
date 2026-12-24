<?php

namespace Tests\Feature\Security;

use App\Models\CartLine;
use App\Models\Order;
use App\Models\TeamInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Reads the list of routes itself, so a page that is added later without protection fails here. */
class EveryRouteTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    /** What a person who only packs may use. */
    private const PACKING = ['api/admin/counts', 'api/admin/orders', 'api/admin/orders/{order}/transition', 'admin/orders/packing-slips', 'admin/orders/{order}/packing-slip'];

    /** What only the super admin may use. */
    private const SUPER = '#^(api/)?admin/(appearance|visitors|server|backups)#';

    /** Open to people who are not signed in, on purpose. */
    private const OPEN = [
        '/', 'up', 'sanctum/csrf-cookie', 'stripe/webhook', '{fallbackPlaceholder}',
        'api/session', 'api/home', 'api/catalog/{category?}', 'api/products/{product}', 'api/sales', 'api/brands',
        'api/apply', 'api/invitations/{token}', 'api/auth/login', 'api/auth/forgot-password', 'api/auth/reset-password',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
    }

    /** @return Collection<int, array{string, string}> method and address of every route that passes $filter */
    private function routes(callable $filter): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RouteItem $r) => $filter($r->uri()))
            ->map(fn (RouteItem $r) => [$r->methods()[0], $r->uri()])->values();
    }

    private function answer(string $method, string $uri): int
    {
        return $this->json($method, '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $uri), '/'))->getStatusCode();
    }

    private function isAdmin(string $uri): bool
    {
        return (bool) preg_match('#^(api/)?admin(/|$)#', $uri);
    }

    public function test_a_guest_only_reaches_the_open_pages(): void
    {
        $open = $this->routes(fn (string $uri) => true)->reject(fn (array $r) => $this->answer(...$r) === 401)->pluck(1)->unique()->sort()->values()->all();

        $this->assertSame(collect(self::OPEN)->sort()->values()->all(), $open);
    }

    public function test_admin_pages_are_for_admins_only(): void
    {
        $routes = $this->routes($this->isAdmin(...));
        $this->assertGreaterThan(50, $routes->count());

        $this->actingAs($this->user('buyer@lumiere.test'));
        foreach ($routes as $route) {
            $this->assertSame(403, $this->answer(...$route), 'A buyer: '.implode(' ', $route));
        }

        $this->actingAs($this->user('warehouse@lumiere.test'));
        foreach ($routes->reject(fn (array $r) => in_array($r[1], self::PACKING, true)) as $route) {
            $this->assertSame(403, $this->answer(...$route), 'Packing only: '.implode(' ', $route));
        }

        $this->actingAs($this->user('admin@lumiere.test'));
        $super = $routes->filter(fn (array $r) => (bool) preg_match(self::SUPER, $r[1]));
        $this->assertGreaterThan(5, $super->count());
        foreach ($super as $route) {
            $this->assertSame(403, $this->answer(...$route), 'An admin: '.implode(' ', $route));
        }
    }

    public function test_a_store_never_reaches_what_belongs_to_another_store(): void
    {
        $other = $this->user('glow@lumiere.test');
        $order = Order::where('company_id', $other->company_id)->firstOrFail();
        $unit = CartLine::firstOrFail();
        $line = $other->cart->lines()->create(['product_id' => $unit->product_id, 'selling_unit_id' => $unit->selling_unit_id, 'quantity' => 12]);
        TeamInvitation::issue(['email' => 'x@example.com', 'name' => 'X', 'company_id' => $other->company_id, 'role' => 'buyer']);
        $theirs = [
            '{order}' => $order->number,
            '{address}' => $other->company->addresses()->value('id'),
            '{document}' => $other->company->documents()->value('id'),
            '{payment}' => $order->payment->id,
            '{member}' => $other->id,
            '{invitation}' => TeamInvitation::where('company_id', $other->company_id)->value('id'),
            '{line}' => $line->id,
        ];

        $this->actingAs($this->user('buyer@lumiere.test'));
        $routes = $this->routes(fn (string $uri) => ! $this->isAdmin($uri) && preg_match('/\{(order|address|document|payment|member|invitation|line)\}/', $uri));
        $this->assertGreaterThan(14, $routes->count());
        foreach ($routes as [$method, $uri]) {
            $status = $this->json($method, '/'.strtr($uri, $theirs), ['line1' => 'Mine now', 'quantity' => 1])->getStatusCode();
            $this->assertContains($status, [403, 404], $method.' '.$uri);
        }

        $this->assertSame(1, $other->cart->lines()->withoutGlobalScopes()->count());
        $this->assertSame($other->company_id, $other->fresh()->company_id);
        $this->assertTrue($order->fresh()->status === $order->status);
    }
}
