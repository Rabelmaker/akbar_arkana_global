<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class KasirAjaOperationsDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('t.is_sandbox', true)->whereNull('m.archived_at')->select('m.id')->get() as $m) {
            $this->populate($m->id);
        }
    }

    public function populate(int $merchant): void
    {
        abort_unless(DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('m.id', $merchant)->where('t.is_sandbox', true)->exists(), 403);
        $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        foreach (['Piring keramik' => 'Ruang makan', 'Gelas kaca' => 'Bar', 'Wajan dapur' => 'Dapur'] as $name => $location) {
            if (! DB::table('inventory_items')->where('merchant_id', $merchant)->where('name', $name)->exists()) {
                DB::table('inventory_items')->insert(['merchant_id' => $merchant, 'kind' => 'packaging', 'name' => $name, 'unit' => 'pcs', 'is_asset' => true, 'stock_units' => 200000, 'cost_price' => '15000', 'selling_price' => '0', 'asset_category' => 'Peralatan', 'asset_location' => $location, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $plate = DB::table('inventory_items')->where('merchant_id', $merchant)->where('name', 'Piring keramik')->value('id');
        $box = DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', false)->where('kind', 'packaging')->value('id');
        $marker = 'sandbox-operations-'.$merchant;
        if (! DB::table('platform_settings')->where('key', $marker)->exists()) {
            DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', false)->whereNull('cost_price')->update(['cost_price' => '1000']);
            DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('products')->where('tenant_id', $tenant)->whereNull('deleted_at')->get() as $p) {
            foreach (['dine_in' => $plate, 'takeaway' => $box] as $mode => $id) {
                DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $merchant, 'product_id' => $p->id, 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => $id, 'quantity' => 1, 'price_included' => true]);
            }
        }
        DB::table('customers')->where('merchant_id', $merchant)->whereNull('pin_hash')->whereNotNull('phone_normalized')->update(['pin_hash' => Hash::make('123456'), 'pin_version' => 1]);
        $products = DB::table('products')->where('tenant_id', $tenant)->pluck('id')->all();
        foreach ([['Diskon seluruh menu', 'discounts', 'all', null], ['Diskon menu pilihan', 'discounts', 'selected', null], ['Voucher pilihan menu', 'vouchers', 'selected', 'PILIH10']] as [$name,$kind,$scope,$code]) {
            if (! DB::table('sales_promotions')->where('merchant_id', $merchant)->where('name', $name)->exists()) {
                DB::table('sales_promotions')->insert(['merchant_id' => $merchant, 'name' => $name, 'kind' => $kind, 'type' => 'percentage', 'value_units' => 1000, 'code' => $code, 'product_scope' => $scope, 'product_ids' => $scope === 'all' ? null : json_encode(array_slice($products, 0, 3)), 'rules_version' => 3, 'is_active' => true, 'min_purchase_minor' => 1000000, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
