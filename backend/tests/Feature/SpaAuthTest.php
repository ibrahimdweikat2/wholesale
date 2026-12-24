<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The React app signs in the way a Sanctum SPA does: CSRF cookie, then session login. */
class SpaAuthTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    public function test_csrf_cookie_then_login_then_the_session_knows_the_user(): void
    {
        $this->seedEverything();

        $this->getJson('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');

        $this->getJson('/api/session')->assertOk()->assertJsonPath('auth.user', null);

        $this->postJson('/api/auth/login', ['email' => 'buyer@lumiere.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('redirect', '/');

        $this->getJson('/api/session')->assertOk()
            ->assertJsonPath('auth.user.email', 'buyer@lumiere.test')
            ->assertJsonPath('can.seePrices', true);

        $this->getJson('/api/cart')->assertOk();

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards(); // the test app keeps guards between requests; a real request starts fresh
        $this->getJson('/api/cart')->assertUnauthorized();
    }

    public function test_staff_are_sent_to_the_back_office_after_login(): void
    {
        $this->seedEverything();

        $this->postJson('/api/auth/login', ['email' => 'warehouse@lumiere.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('redirect', '/admin/orders');
    }

    public function test_a_store_that_waits_for_approval_is_sent_to_its_application(): void
    {
        $this->seedEverything();

        $this->postJson('/api/auth/login', ['email' => 'rose@lumiere.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('redirect', '/account');
    }

    public function test_requests_without_a_stateful_origin_do_not_get_a_session(): void
    {
        $this->withoutHeader('Origin')
            ->getJson('/api/session')
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'));
    }
}
