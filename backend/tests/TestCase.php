<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Requests come from the React app, as in the browser: Sanctum treats them
        // as stateful (session cookie) because the Origin is a stateful domain.
        $this->withHeader('Origin', 'http://localhost:5173');

        // A wrong sign-in takes half a second on purpose. Not here.
        config(['auth.timebox_duration' => 0]);
    }

    /** Somebody else signs in: a new browser, with none of the previous person's session. */
    public function be(Authenticatable $user, $guard = null): static
    {
        if ($this->app['auth']->guard('web')->id() !== $user->getAuthIdentifier()) {
            $this->flushSession();
        }
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return parent::be($user, $guard);
    }

    /**
     * Every request starts with the "web" guard, as on a server. Within one test the API's "auth:sanctum" would stay.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->shouldUse('web');

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
