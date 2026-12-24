<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\CartLine;
use App\Models\TeamInvitation;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** How often somebody may ask. Every limit answers 429 and starts again after its minute. */
class LimitsTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
    }

    /** @param callable(): int $ask one request, answers its status */
    private function assertLimit(int $times, callable $ask): void
    {
        for ($i = 1; $i <= $times; $i++) {
            $this->assertNotSame(429, $ask(), 'request '.$i);
        }
        $this->assertSame(429, $ask());
    }

    public function test_the_whole_api_has_a_limit_for_each_visitor(): void
    {
        $this->assertLimit(300, fn () => $this->getJson('/api/brands')->getStatusCode());

        // Somebody who is signed in has a count of their own, also behind the same address.
        $this->actingAs($this->user('buyer@lumiere.test'))->getJson('/api/brands')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'suspicious.too_many_requests')->count());

        auth()->logout();
        app('auth')->forgetGuards();
        $this->travel(61)->seconds();
        $this->getJson('/api/brands')->assertOk();
    }

    public function test_placing_orders_has_a_limit(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->assertLimit(10, fn () => $this->postJson('/api/checkout', [])->getStatusCode());
    }

    public function test_the_quick_order_has_a_limit_and_a_longest_list(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $line = "MX488 1\n";

        $before = CartLine::sum('quantity');
        $this->postJson('/api/cart/quick-order', ['lines' => str_repeat($line, CartService::QUICK_LINES + 1)])
            ->assertJsonPath('toast.message', 'That is a list of '.(CartService::QUICK_LINES + 1).' lines. Send up to '.CartService::QUICK_LINES.' at a time.');
        $this->assertSame($before, CartLine::sum('quantity'));
        $this->assertLimit(29, fn () => $this->postJson('/api/cart/quick-order/check', ['lines' => $line])->getStatusCode());
    }

    public function test_nobody_can_try_invitation_links_without_end(): void
    {
        $token = TeamInvitation::issue(['email' => 'new@example.com', 'name' => 'New', 'role' => 'admin']);

        $this->getJson('/api/invitations/'.$token)->assertOk();
        $this->assertLimit(19, fn () => $this->getJson('/api/invitations/'.bin2hex(random_bytes(20)))->getStatusCode());
        $this->getJson('/api/invitations/'.$token)->assertTooManyRequests();
    }

    public function test_an_admin_account_cannot_send_invitations_without_end(): void
    {
        $this->actingAs($this->user('owner@lumiere.test'));
        $this->assertLimit(30, fn () => $this->postJson('/api/admin/team/invitations', [])->getStatusCode());
    }
}
