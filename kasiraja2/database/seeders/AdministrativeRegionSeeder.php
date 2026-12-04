<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdministrativeRegionSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(resource_path('data/regions/indonesia.json')), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data): void {
            foreach (['province', 'city', 'district'] as $level) {
                foreach (array_chunk(array_values(array_filter($data['regions'], fn ($row) => $row['level'] === $level)), 200) as $chunk) {
                    DB::table('administrative_regions')->upsert($chunk, ['code'], ['name', 'parent_code', 'level']);
                }
            }
        });
    }
}
