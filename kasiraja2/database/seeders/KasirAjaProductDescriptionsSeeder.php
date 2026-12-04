<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KasirAjaProductDescriptionsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Deskripsi fixture hanya untuk lokal/pengujian.');
        }
        $owners = DB::table('users')->where('is_demo_account', true)->whereIn('email', ['admin@kasiraja.test', 'loyalty@kasiraja.test'])->pluck('id');
        $tenants = DB::table('tenants')->whereIn('owner_id', $owners)->pluck('id');
        $cafe = json_decode(file_get_contents(database_path('seeders/data/cafe-products.json')), true, flags: JSON_THROW_ON_ERROR)['products'];
        $rr = json_decode(file_get_contents(database_path('seeders/data/loyalty-product-descriptions.json')), true, flags: JSON_THROW_ON_ERROR);
        $items = [];
        foreach ($cafe as $item) {
            $items[$item['code']] = $item;
        }$items = [...$items, ...$rr];
        $updated = DB::transaction(function () use ($tenants, $items) {
            $count = 0;
            foreach (DB::table('products')->whereIn('tenant_id', $tenants)->whereNull('deleted_at')->whereIn('sku', array_keys($items))->lockForUpdate()->get() as $product) {
                $item = $items[$product->sku];
                if ($product->name !== $item['name']) {
                    continue;
                }
                $old = $product->description ?? '';
                $legacy = str_contains($old, 'Contoh stok habis;') || str_contains($old, 'Resep mencatat seluruh komponen paket.') || str_contains($old, 'tanpa pemakaian stok atau kemasan.') || str_contains($old, 'Air putih gratis untuk dine-in, disajikan dengan gelas kaca pakai ulang.');
                if (trim($old) !== '' && ! $legacy) {
                    continue;
                }
                $count += DB::table('products')->where('id', $product->id)->where('tenant_id', $product->tenant_id)->update(['description' => $item['description'], 'updated_at' => now()]);
            }

return $count;
        });
        $this->command?->info($updated.' deskripsi produk dilengkapi; deskripsi pemilik yang sudah ada dipertahankan.');
    }
}
