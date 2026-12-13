<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The design's catalog plus demo staff, stores and orders.
     * Demo sign-ins (password "password"): owner@lumiere.test (super admin), admin@lumiere.test,
     * warehouse@lumiere.test (packing only), buyer@lumiere.test (approved store), rose@lumiere.test (pending).
     */
    public function run(): void
    {
        $this->call([
            DesignCatalogSeeder::class,
            DemoAccountsSeeder::class,
        ]);
    }
}
