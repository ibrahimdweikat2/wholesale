<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The React app (http://localhost:5173) calls the API on another origin with
 * cookies. The browser only allows that when the API names the exact origin and
 * allows credentials (config/cors.php).
 */
class CorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_from_the_react_app_is_allowed_with_credentials(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,x-xsrf-token,x-requested-with',
        ])->options('/api/cart/lines')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE')
            ->assertHeader('Access-Control-Allow-Headers', 'accept, content-type, x-requested-with, x-xsrf-token');
    }

    public function test_simple_requests_from_the_react_app_get_the_cors_headers(): void
    {
        $this->getJson('/api/session')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->getJson('/sanctum/csrf-cookie')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_other_origins_are_not_allowed(): void
    {
        // With one allowed origin the API always names that origin, so the browser blocks every other caller.
        foreach (['http://evil.test', 'http://127.0.0.1:5173', 'http://localhost:3000'] as $origin) {
            $allowed = $this->withHeaders(['Origin' => $origin, 'Access-Control-Request-Method' => 'POST'])
                ->options('/api/cart/lines')
                ->headers->get('Access-Control-Allow-Origin');

            $this->assertNotSame($origin, $allowed, "$origin must not be allowed");
        }
    }

    public function test_the_origin_is_never_a_wildcard(): void
    {
        foreach (['origins', 'methods', 'headers'] as $what) {
            $this->assertNotContains('*', config('cors.allowed_'.$what));
        }
        $this->assertTrue(config('cors.supports_credentials'));
    }
}
