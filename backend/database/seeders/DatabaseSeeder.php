<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The design's catalog plus, on a development machine, demo staff, stores and orders.
     * Demo sign-ins (password "password"): owner@lumiere.test (super admin), admin@lumiere.test,
     * warehouse@lumiere.test (packing only), buyer@lumiere.test (approved store), rose@lumiere.test (pending).
     */
    public function run(): void
    {
        $this->call(DesignCatalogSeeder::class);
        $this->call(HomePicturesSeeder::class);

        if (DemoAccountsSeeder::allowed()) {
            $this->call(DemoAccountsSeeder::class);
        } else {
            $this->command?->warn('The demo accounts were left out on this server. Make the first super admin with: php artisan admin:invite');
        }
    }
}
