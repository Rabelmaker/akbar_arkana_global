<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KasirAjaProductPromotionsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Contoh promosi hanya untuk fixture lokal.');
        }
        $shops = DB::table('merchants')->join('tenants', 'tenants.id', '=', 'merchants.tenant_id')->join('users', 'users.id', '=', 'tenants.owner_id')->where('users.is_demo_account', true)->select('merchants.id', 'merchants.tenant_id')->get();
        foreach ($shops as $shop) {
            $products = DB::table('products')->where('tenant_id', $shop->tenant_id)->whereNull('deleted_at')->where('is_active', true)->orderBy('id')->limit(2)->get();
            if ($products->count() < 2) {
                continue;
            }
            foreach ([['DEMO: Diskon produk 10%', 'discounts', 'percentage', 1000, null, 0], ['DEMO: Hemat produk Rp3.000', 'discounts', 'fixed', 300000, null, 1], ['DEMO: Voucher produk Rp5.000', 'vouchers', 'fixed', 500000, 'DEMOHEMAT', 0], ['DEMO: Voucher tukar poin 10%', 'vouchers', 'percentage', 1000, null, 1]] as $i => $sample) {
                [$name,$kind,$type,$value,$code,$target] = $sample;
                if (DB::table('sales_promotions')->where('merchant_id', $shop->id)->where('name', $name)->exists()) {
                    continue;
                }DB::table('sales_promotions')->insert(['merchant_id' => $shop->id, 'name' => $name, 'kind' => $kind, 'type' => $type, 'value_units' => $value, 'code' => $code, 'issuance_mode' => $i === 3 ? 'points' : 'public', 'point_cost' => $i === 3 ? 100 : 0, 'valid_days' => 30, 'rules_version' => 2, 'product_scope' => 'selected', 'product_ids' => json_encode([$products[$target]->id]), 'is_active' => true, 'min_purchase_minor' => 0, 'max_discount_minor' => 1000000, 'start_date' => now()->subMinute(), 'end_date' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
