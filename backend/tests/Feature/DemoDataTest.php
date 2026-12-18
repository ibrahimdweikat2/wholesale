<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/** The demo accounts have a known password and one of them is a super admin: only for a development machine. */
class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_accounts_stay_off_a_real_server(): void
    {
        Storage::fake('public');

        foreach (['staging', 'production'] as $env) {
            $this->app['env'] = $env;
            $this->assertThrows(fn () => Artisan::call('db:seed', ['--class' => DemoAccountsSeeder::class, '--force' => true]), LogicException::class);
        }

        $this->artisan('db:seed', ['--force' => true])->expectsOutputToContain('php artisan admin:invite')->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertGreaterThan(0, Product::count(), 'the catalog of the design is still there for a staging server');
    }
}
