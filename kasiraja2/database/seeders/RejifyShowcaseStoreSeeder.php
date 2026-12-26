<?php

namespace Database\Seeders;

use App\Domains\Catalog\ProductPhotoFiles;
use App\Domains\Catalog\ProductStock;
use App\Domains\Operations\CashShifts;
use App\Domains\Operations\PosSales;
use App\Domains\Operations\SalePricing;
use App\Domains\Operations\SalePromotions;
use App\Domains\Operations\SaleTax;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local-only, transaction-backed store examples; no provider integrations. */
class RejifyShowcaseStoreSeeder
{
    public function populate(Request $r, int $tenant, int $merchant): void
    {
        abort_unless(\App\Support\DemoEnvironment::allowed() && $r->user()->is_demo_account, 403);
        abort_unless(DB::table('tenants')->where('id', $tenant)->where('owner_id', $r->user()->id)->where('is_sandbox', false)->exists(), 403);
        $cat = DB::table('product_categories')->insertGetId(['tenant_id' => $tenant, 'name' => 'Minuman', 'code' => 'SBX', 'name_key' => 'minuman', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('product_categories')->insertGetId(['tenant_id' => $tenant, 'name' => 'Makanan', 'code' => 'FOOD', 'name_key' => 'makanan', 'menu_kind' => 'food', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $subcat = DB::table('product_categories')->insertGetId(['tenant_id' => $tenant, 'parent_id' => $cat, 'name' => 'Kopi', 'code' => 'COFFEE', 'name_key' => 'kopi', 'menu_kind' => 'beverage', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $packing = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'kind' => 'packaging', 'name' => 'Cup kertas 12 oz', 'unit' => 'pcs', 'stock_units' => 10000000, 'selling_price' => '1000', 'cost_price' => '500', 'created_at' => now(), 'updated_at' => now()]);
        $ingredient = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'kind' => 'ingredients', 'name' => 'Tepung terigu', 'unit' => 'gram', 'stock_units' => 100000000, 'selling_price' => '100', 'cost_price' => '50', 'created_at' => now(), 'updated_at' => now()]);
        $group = DB::table('addon_groups')->insertGetId(['tenant_id' => $tenant, 'name' => 'Tambahan minuman', 'name_key' => 'tambahan minuman', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('addon_options')->insert(['tenant_id' => $tenant, 'group_id' => $group, 'name' => 'Extra shot', 'name_key' => 'extra shot', 'price_delta' => '5000', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $productIds = [];
        foreach (['Kopi Susu', 'Americano', 'Croissant', 'Nasi Ayam', 'Teh Lemon', 'Pasta'] as $i => $name) {
            $product = DB::table('products')->insertGetId(['tenant_id' => $tenant, 'category_id' => $i < 2 ? $subcat : (in_array($i, [2, 3, 5]) ? $food : $cat), 'name' => $name, 'sku' => 'CONTOH-'.$tenant.'-'.$i, 'description' => 'Menu sintetis untuk mencoba katalog, pilihan produk, promosi dan checkout.', 'selling_price' => (string) (20000 + $i * 2000), 'cost_price' => '8000', 'type' => $i === 5 ? 'recipe' : 'retail', 'has_variants' => $i === 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $productIds[] = $product;
            $photo = (string) Str::uuid();
            app(ProductPhotoFiles::class)->store(new UploadedFile(public_path('kasiraja-light.png'), 'sandbox.png', 'image/png', null, true), $tenant, $product, $photo);
            DB::table('products')->where('id', $product)->update(['photo_key' => $photo]);
            $opening = [0 => 100];
            if ($i === 0) {
                $opening = [];
                foreach (['M', 'L'] as $size) {
                    $variant = DB::table('product_variants')->insertGetId(['tenant_id' => $tenant, 'product_id' => $product, 'name' => $size, 'name_key' => strtolower($size), 'sku' => 'CONTOH-'.$tenant.'-'.$size, 'selling_price' => '25000', 'is_active' => true, 'custom_configuration' => false, 'created_at' => now(), 'updated_at' => now()]);
                    $opening[$variant] = 100;
                }
            }
            if ($i === 5) {
                DB::table('recipe_components')->insert(['merchant_id' => $merchant, 'product_id' => $product, 'inventory_item_id' => $ingredient, 'quantity' => '100', 'created_at' => now(), 'updated_at' => now()]);
            } else {
                app(ProductStock::class)->sync($tenant, $merchant, $product, $r->user()->id, $opening);
            }
            if ($i === 0) {
                DB::table('product_packaging')->insert(['merchant_id' => $merchant, 'product_id' => $product, 'inventory_item_id' => $packing, 'quantity' => '1', 'use_master_price' => true, 'price_included' => true]);
            }
            DB::table('product_addon_groups')->insert(['tenant_id' => $tenant, 'product_id' => $product, 'group_id' => $group]);
        }
        foreach (['Meja 01', 'Meja 02'] as $name) {
            DB::table('dining_tables')->insert(['merchant_id' => $merchant, 'name' => $name, 'capacity' => 4, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['Sari', 'Budi'] as $name) {
            DB::table('customers')->insert(['merchant_id' => $merchant, 'name' => $name, 'email' => strtolower($name).'.pelanggan@rejify.test', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('merchants')->where('id', $merchant)->update(['qris_mode' => 'static', 'tax_enabled' => false]);
        DB::table('loyalty_settings')->insert(['merchant_id' => $merchant, 'enabled' => true, 'mode' => 'fixed', 'points' => 1, 'step_minor' => 1000000, 'minimum_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['Diskon Contoh', 'discounts', null, 'public'], ['Voucher Contoh', 'vouchers', 'HEMAT10', 'public'], ['Hadiah Contoh', 'vouchers', null, 'points']] as [$name,$kind,$code,$issuance]) {
            DB::table('sales_promotions')->insert(['merchant_id' => $merchant, 'name' => $name, 'kind' => $kind, 'type' => 'percentage', 'value_units' => 1000, 'code' => $code, 'issuance_mode' => $issuance, 'point_cost' => $issuance === 'points' ? 10 : 0, 'valid_days' => 30, 'rules_version' => 2, 'product_scope' => 'selected', 'product_ids' => json_encode([$productIds[1]]), 'is_active' => true, 'min_purchase_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $r->session()->put('merchant_id', $merchant);
        $request = Request::create('/', 'POST', ['request_id' => bin2hex(random_bytes(16)), 'name' => 'Shift Contoh', 'opening_amount' => '100000']);
        $request->setLaravelSession($r->session());
        $request->setUserResolver(fn () => $r->user());
        app(CashShifts::class)->store($request, $merchant);
        $asset = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'kind' => 'packaging', 'name' => 'Piring keramik', 'unit' => 'pcs', 'is_asset' => true, 'stock_units' => 200000, 'cost_price' => '15000', 'selling_price' => '0', 'asset_category' => 'Peralatan', 'asset_location' => 'Ruang makan', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('asset_events')->insert(['merchant_id' => $merchant, 'inventory_item_id' => $asset, 'user_id' => $r->user()->id, 'reason' => 'Contoh pemeriksaan peralatan awal', 'snapshot' => json_encode(['action' => 'fixture', 'good' => 20, 'damaged' => 0, 'missing' => 0]), 'created_at' => now()]);
        foreach ($productIds as $product) {
            foreach (['dine_in', 'takeaway'] as $mode) {
                DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $merchant, 'product_id' => $product, 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => $mode === 'dine_in' ? $asset : $packing, 'quantity' => 1, 'price_included' => true]);
            }
        }
        foreach (['cash', 'transfer', 'qris_static'] as $method) {
            $items = [['product_id' => $productIds[2], 'quantity' => $method === 'cash' ? 3 : 1, 'addon_ids' => []]];
            $quote = app(SalePricing::class)->prepare($tenant, $merchant, $items);
            $promotion = app(SalePromotions::class)->calculate($merchant, $quote['total'], [], $quote['lines']);
            $quote['total'] = app(SaleTax::class)->calculate($merchant, $promotion['total_minor'])['total_minor'];
            $sale = Request::create('/', 'POST', ['request_id' => bin2hex(random_bytes(16)), 'items' => $items, 'method' => $method, 'paid' => true, 'received_amount' => (string) ($quote['total'] / 100), 'expected_total_minor' => $quote['total']]);
            $sale->setLaravelSession($r->session());
            $sale->setUserResolver(fn () => $r->user());
            $created = app(PosSales::class)->checkout($sale, $merchant)->getData(true);
            if ($method === 'cash') {
                DB::table('sales_orders')->where('id', $created['id'])->update(['status' => 'preparing']);
                DB::table('sales_order_lines')->where('order_id', $created['id'])->update(['ready_quantity' => 0]);
            }
        }

    }
}
