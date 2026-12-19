<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;

class InventoryUnits
{
    public static function definitions(): array
    {
        return json_decode(file_get_contents(resource_path('data/inventory-units.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function normalize(string $value): string
    {
        $v = mb_strtolower(trim($value));

        return ['gram' => 'g', 'kilogram' => 'kg', 'milligram' => 'mg', 'miligram' => 'mg', 'liter' => 'l', 'litre' => 'l', 'milliliter' => 'ml', 'mililiter' => 'ml', 'buah' => 'pcs', 'pak' => 'pack', 'dozen' => 'lusin', 'pair' => 'pasang', 'tonne' => 'ton'][$v] ?? $v;
    }

    public static function choices(): array
    {
        $all = collect(self::definitions())->keyBy('code');
        foreach (DB::table('inventory_units')->orderBy('name')->get() as $row) {
            $code = self::normalize($row->code);
            if (! $all->has($code)) {
                $all->put($code, ['code' => $code, 'name' => $row->name, 'group' => 'custom', 'factor' => null]);
            }
        }

        return $all->values()->all();
    }

    public static function seed(): void
    {
        foreach (self::definitions() as $d) {
            DB::table('inventory_units')->insertOrIgnore(['code' => $d['code'], 'name' => $d['name']]);
        }
    }
}
