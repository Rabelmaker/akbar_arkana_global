<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KasirAjaCatalogCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Pembersihan fixture hanya untuk lokal/pengujian.');
        }
        DB::transaction(function (): void {
            $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
            $tenant = DB::table('tenants')->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            if (! $owner->is_demo_account || $tenant->name !== 'KasirAja Demo') {
                throw new RuntimeException('Pembersihan dibatasi pada tenant fixture.');
            }
            $branches = DB::table('merchants')->where('tenant_id', $tenant->id)->whereIn('name', ['Demo Pusat', 'Demo Cabang'])->pluck('id');
            foreach (['products', 'product_variants'] as $table) {
                foreach (DB::table($table)->where('tenant_id', $tenant->id)->where('sku', 'like', 'DEMO-CF50-%')->get(['id', 'sku']) as $row) {
                    DB::table($table)->where('id', $row->id)->update(['sku' => substr($row->sku, 5)]);
                }
            }
            foreach (['product_categories', 'addon_groups'] as $table) {
                foreach (DB::table($table)->where('tenant_id', $tenant->id)->where('name', 'like', 'Kafe · %')->get(['id', 'name']) as $row) {
                    $name = mb_substr($row->name, 7);
                    DB::table($table)->where('id', $row->id)->update(['name' => $name, 'name_key' => mb_strtolower($name)]);
                }
            }
            foreach (DB::table('inventory_items')->whereIn('merchant_id', $branches)->where('note', 'like', 'Fixture CF50;%')->where('name', 'like', 'Kafe · %')->get(['id', 'name']) as $row) {
                DB::table('inventory_items')->where('id', $row->id)->update(['name' => mb_substr($row->name, 7)]);
            }
            DB::table('products')->where('tenant_id', $tenant->id)->where('sku', 'like', 'CF50-%')->where('description', 'like', '%Menu contoh sintetis kafe.%')->update(['description' => null]);
            $legacy = ['DEMO-KOPI-SUSU', 'DEMO-AMERICANO', 'DEMO-CAPPUCCINO', 'DEMO-MATCHA', 'DEMO-COKELAT', 'DEMO-LEMON-TEA', 'DEMO-CROISSANT', 'DEMO-ROTI', 'DEMO-NASI-AYAM'];
            DB::table('products')->where('tenant_id', $tenant->id)->whereIn('sku', $legacy)->whereNull('deleted_at')->update(['deleted_at' => now(), 'is_active' => false]);
            $groups = DB::table('addon_groups')->where('tenant_id', $tenant->id)->where('name_key', 'demo tambahan')->pluck('id');
            DB::table('addon_options')->whereIn('group_id', $groups)->whereNull('deleted_at')->update(['deleted_at' => now(), 'is_active' => false]);
            DB::table('addon_groups')->whereIn('id', $groups)->whereNull('deleted_at')->update(['deleted_at' => now(), 'is_active' => false]);
            DB::table('inventory_items')->whereIn('merchant_id', $branches)->whereIn('name', ['Demo bahan resep', 'Demo kemasan'])->whereNull('archived_at')->update(['archived_at' => now()]);
            DB::table('product_categories')->where('tenant_id', $tenant->id)->whereIn('name', ['Demo Kopi', 'Demo Non-Kopi', 'Demo Makanan'])->whereNull('archived_at')->update(['archived_at' => now()]);
        });
    }
}
