<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            CatalogSeeder::class,
            ExpandedCarCatalogSeeder::class,
            PlanSeeder::class,
            FinancieraSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
