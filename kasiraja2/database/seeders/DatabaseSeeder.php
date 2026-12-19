<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(KasirAjaSaasSeeder::class);
        $this->call(StoreOperationsDefaultsSeeder::class);
        $this->call(InventoryUnitSeeder::class);
        $this->call(AdministrativeRegionSeeder::class);
        if (app()->environment('local', 'testing')) {
            $this->call(KasirAjaOperationalSeeder::class);
        }
    }
}
