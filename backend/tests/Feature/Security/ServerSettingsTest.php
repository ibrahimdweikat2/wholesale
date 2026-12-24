<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServerSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SAFE = [
        'app.debug' => false,
        'app.url' => 'https://api.example.com',
        'app.frontend_url' => 'https://example.com',
        'cors.allowed_origins' => ['https://example.com'],
        'sanctum.stateful' => ['example.com'],
        'session.secure' => true,
        'session.http_only' => true,
        'session.same_site' => 'lax',
        'session.encrypt' => true,
        'hashing.bcrypt.rounds' => 12,
        'cashier.secret' => 'sk_live_not_a_real_key',
        'cashier.webhook.secret' => 'whsec_fake',
        'mail.default' => 'smtp',
        'database.connections.shop' => ['driver' => 'mariadb', 'username' => 'amana', 'password' => 'long'],
    ];

    /**
     * What the check says on a live server with the given settings.
     *
     * @param  array<string, mixed>  $settings
     * @return array{int, string}
     */
    private function check(array $settings = []): array
    {
        $before = app()->environment();
        app()->instance('env', 'production');
        config([...self::SAFE, ...$settings]);
        // Only the name of the connection is looked at; the trial database stays the one that is asked.
        $default = config('database.default');
        config(['database.connections.'.$default => [...config('database.connections.'.$default), ...config('database.connections.shop')]]);
        try {
            return [Artisan::call('security:check'), Artisan::output()];
        } finally {
            app()->instance('env', $before);
        }
    }

    public function test_a_server_that_is_set_up_well_passes(): void
    {
        User::factory()->create(['role' => Role::SuperAdmin]);
        [$code, $said] = $this->check();

        $this->assertStringNotContainsString('PROBLEM', $said);
        $this->assertSame(0, $code);
        foreach (['sk_live', 'whsec', 'long'] as $secret) {
            $this->assertStringNotContainsString($secret, $said);
        }
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('mistakes')]
    public function test_each_mistake_is_found(string $what, array $settings): void
    {
        User::factory()->create(['role' => Role::SuperAdmin]);
        [$code, $said] = $this->check($settings);

        $this->assertSame(1, $code);
        $this->assertSame(1, substr_count($said, 'PROBLEM'), $said);
        $this->assertMatchesRegularExpression('/PROBLEM\s+'.preg_quote($what, '/').'/', $said);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function mistakes(): iterable
    {
        yield 'debug' => ['Errors do not show code', ['app.debug' => true]];
        yield 'http api' => ['The API has an https', ['app.url' => 'http://api.example.com']];
        yield 'http store' => ['The store has an https', ['app.frontend_url' => 'http://example.com']];
        yield 'any origin' => ['Only our own site may call', ['cors.allowed_origins' => ['*']]];
        yield 'http origin' => ['Only our own site may call', ['cors.allowed_origins' => ['https://example.com', 'http://localhost:5173']]];
        yield 'stateful localhost' => ['Only our own site signs in', ['sanctum.stateful' => ['example.com', 'localhost:5173']]];
        yield 'cookie over http' => ['The session cookie travels', ['session.secure' => null]];
        yield 'cookie for scripts' => ['Scripts cannot read', ['session.http_only' => false]];
        yield 'cookie for other sites' => ['Other sites cannot use', ['session.same_site' => 'none']];
        yield 'plain sessions' => ['Sessions are encrypted', ['session.encrypt' => false]];
        yield 'weak hash' => ['Passwords are hashed', ['hashing.bcrypt.rounds' => 4]];
        yield 'long reset link' => ['Links to reset', ['auth.passwords.users.expire' => 600]];
        yield 'database root' => ['The database has a user', ['database.connections.shop' => ['driver' => 'mariadb', 'username' => 'root', 'password' => 'x']]];
        yield 'no webhook secret' => ['Payment messages', ['cashier.webhook.secret' => null]];
    }

    public function test_demo_accounts_and_a_missing_super_admin_are_found(): void
    {
        User::factory()->create(['email' => 'owner@lumiere.test', 'role' => Role::Admin]);
        [$code, $said] = $this->check();

        $this->assertSame(1, $code);
        $this->assertMatchesRegularExpression('/PROBLEM\s+There are no demo accounts/', $said);
        $this->assertMatchesRegularExpression('/PROBLEM\s+The store has a super admin/', $said);
    }

    /**
     * A file of config/ as it is read with these lines in .env.
     *
     * @param  array<string, string>  $lines
     * @return array<string, mixed>
     */
    private function configWith(string $file, array $lines): array
    {
        $env = Env::getRepository();
        $before = array_map(fn (string $key) => $env->get($key), array_combine(array_keys($lines), array_keys($lines)));
        try {
            foreach ($lines as $key => $value) {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("$key=$value");
            }

            return require config_path($file.'.php');
        } finally {
            foreach ($before as $key => $value) {
                if ($value === null) {
                    unset($_SERVER[$key], $_ENV[$key]);
                    putenv($key);
                } else {
                    $_SERVER[$key] = $_ENV[$key] = $value;
                    putenv("$key=$value");
                }
            }
        }
    }

    public function test_debug_stays_off_in_the_live_store_whatever_env_says(): void
    {
        $this->assertFalse($this->configWith('app', ['APP_ENV' => 'production', 'APP_DEBUG' => 'true'])['debug']);
        $this->assertTrue($this->configWith('app', ['APP_ENV' => 'local', 'APP_DEBUG' => 'true'])['debug']);
    }

    public function test_a_star_in_the_origins_is_ignored(): void
    {
        $origins = $this->configWith('cors', ['CORS_ALLOWED_ORIGINS' => 'https://example.com, *, https://*.example.org'])['allowed_origins'];

        $this->assertSame(['https://example.com'], $origins);
    }

    public function test_links_of_the_live_store_are_https(): void
    {
        $this->assertStringStartsWith('http://', route('home'));

        app()->instance('env', 'production');
        try {
            (new AppServiceProvider(app()))->boot();
            $this->assertStringStartsWith('https://', route('home'));
            $this->assertStringStartsWith('https://', URL::temporarySignedRoute('documents.file', now()->addMinute(), ['document' => 1]));
        } finally {
            app()->instance('env', 'testing');
            (new AppServiceProvider(app()))->boot();
        }
    }

    public function test_pages_of_packages_that_we_do_not_use_are_gone(): void
    {
        $addresses = collect(Route::getRoutes()->getRoutes())->map->uri();

        $this->assertSame([], $addresses->filter(fn (string $uri) => str_starts_with($uri, 'storage/') || str_starts_with($uri, 'stripe/payment'))->values()->all());
        $this->assertContains('stripe/webhook', $addresses);
    }
}
