<?php

namespace Database\Seeders;

use App\Domains\Operations\InventoryUnits;
use Illuminate\Database\Seeder;

class InventoryUnitSeeder extends Seeder
{
    public function run(): void
    {
        InventoryUnits::seed();
    }
}
