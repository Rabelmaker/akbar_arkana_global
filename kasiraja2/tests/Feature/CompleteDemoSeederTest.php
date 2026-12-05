<?php

use Database\Seeders\KasirAjaCompleteDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('complete fixtures are isolated repeatable and preserve edited balances and historical costs', function () {
    Storage::fake('local');
    $this->seed(KasirAjaCompleteDemoSeeder::class);
    $tenant = DB::table('tenants')->where('name', 'KasirAja Demo')->firstOrFail();
    expect(DB::table('products')->where('tenant_id', $tenant->id)->where('sku', 'like', 'CF50-%')->count())->toBe(50);
    $sandbox = DB::table('tenants')->where('is_sandbox', true)->firstOrFail();
    $shop = DB::table('merchants')->where('tenant_id', $sandbox->id)->firstOrFail();
    expect(DB::table('sales_orders')->where('merchant_id', $shop->id)->whereNotNull('kitchen_completed_at')->count())->toBeGreaterThan(0);
    expect(DB::table('sales_order_lines as l')->join('sales_orders as o', 'o.id', '=', 'l.order_id')->where('o.merchant_id', $shop->id)->whereNotNull('l.cost_snapshot')->count())->toBeGreaterThan(6);
    $ingredient = DB::table('inventory_items')->where('merchant_id', $shop->id)->where('kind', 'ingredients')->firstOrFail();
    DB::table('inventory_items')->where('id', $ingredient->id)->update(['cost_price' => null, 'stock_units' => 120000]);
    $orders = DB::table('sales_orders')->count();
    $lines = DB::table('sales_order_lines')->orderBy('id')->get()->toJson();
    $this->seed(KasirAjaCompleteDemoSeeder::class);
    expect(DB::table('sales_orders')->count())->toBe($orders)->and(DB::table('sales_order_lines')->orderBy('id')->get()->toJson())->toBe($lines);
    $this->assertDatabaseHas('inventory_items', ['id' => $ingredient->id, 'cost_price' => null, 'stock_units' => 120000]);
});
