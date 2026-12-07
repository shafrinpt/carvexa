<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CoreSeeder::class);

        // Demo catalogue/customers only outside production, or when explicitly requested.
        if (! app()->isProduction() || env('SEED_DEMO_DATA', false)) {
            $this->call(CatalogSeeder::class);
            $this->call(DemoSeeder::class);
        }
    }
}
