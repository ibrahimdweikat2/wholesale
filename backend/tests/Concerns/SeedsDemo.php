<?php

namespace Tests\Concerns;

use App\Domain\Pricing\OfferResolver;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DesignCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

trait SeedsDemo
{
    protected function seedCatalog(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(DesignCatalogSeeder::class);
        $this->fillPayee();
        app()->forgetScopedInstances();
        app(OfferResolver::class)->flush();
    }

    protected function seedEverything(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(DatabaseSeeder::class);
        app()->forgetScopedInstances();
    }

    /** Zelle and checks are offered only after the owner wrote where the money goes (PlaceOrder::enabledMethods). */
    protected function fillPayee(): void
    {
        Settings::set('payments', ['zelle_handle' => 'pay@store.test', 'zelle_name' => 'Test Store LLC', 'check_payable_to' => 'Test Store LLC']);
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }
}
