<?php

namespace Tests\Concerns;

use App\Domain\Pricing\OfferResolver;
use App\Models\User;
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

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }
}
