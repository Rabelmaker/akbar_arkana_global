<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('product minimums are independent per SKU and never change balances or ledger history', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($owner)->withSession(['merchant_id' => $merchant]);
    $base = '/api/v1/catalog/'.$merchant;
    $category = $this->postJson($base.'/categories', ['name' => 'Persediaan', 'parent_id' => null], $headers)->assertCreated()->json('id');
    $payload = ['name' => 'Ritel minimum', 'sku' => 'MIN-01', 'category_id' => $category, 'type' => 'retail', 'selling_price' => '15000', 'is_active' => true, 'has_variants' => true,
        'configuration' => ['variants' => [['name' => 'Kecil', 'sku' => 'MIN-S', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 2, 'minimum_stock' => 2], ['name' => 'Besar', 'sku' => 'MIN-L', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 4, 'minimum_stock' => 1]]]];
    $product = $this->postJson($base.'/products', $payload, $headers)->assertCreated()->assertJsonPath('low_stock', true)->json('id');
    $stock = $base.'/products/'.$product.'/stock';
    $data = $this->getJson($stock, $headers)->assertOk()->assertJsonPath('items.0.minimum_stock', 2)->assertJsonPath('items.1.minimum_stock', 1)->json('items');
    $before = DB::table('inventory_movements')->count();
    $this->putJson($stock.'/minimum', ['variant_id' => $data[0]['variant_id'], 'minimum_stock' => 1], $headers)->assertOk()->assertJsonPath('items.0.stock_units', 20000)->assertJsonPath('items.0.minimum_stock', 1);
    expect(DB::table('inventory_movements')->count())->toBe($before);
    $this->getJson($base.'/products/'.$product, $headers)->assertOk()->assertJsonPath('low_stock', false);
    foreach ([-1, '0.5'] as $invalid) {
        $this->putJson($stock.'/minimum', ['variant_id' => $data[0]['variant_id'], 'minimum_stock' => $invalid], $headers)->assertUnprocessable()->assertJsonValidationErrors('minimum_stock');
    }
    $this->putJson($stock.'/minimum', ['variant_id' => 999999, 'minimum_stock' => 3], $headers)->assertUnprocessable();
    $this->putJson('/api/v1/catalog/'.$other.'/products/'.$product.'/stock/minimum', ['variant_id' => $data[0]['variant_id'], 'minimum_stock' => 3], $headers)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->putJson($stock.'/minimum', ['variant_id' => $data[0]['variant_id'], 'minimum_stock' => 3], $headers)->assertForbidden();
});

test('inventory warnings use exact units and exclude assets archived and other branch inventory', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs(User::where('email', 'admin@kasiraja.test')->firstOrFail())->withSession(['merchant_id' => $merchant]);
    $base = '/api/v1/operations/'.$merchant;
    $ingredient = $this->postJson($base.'/ingredients', ['name' => 'Garam minimum', 'unit' => 'g', 'minimum_stock' => '2.0001'], $headers)->assertCreated()->assertJsonPath('minimum_stock_units', 20001)->json('id');
    $packaging = $this->postJson($base.'/packaging', ['name' => 'Kotak minimum', 'unit' => 'pcs', 'minimum_stock' => '10', 'selling_price' => '1000'], $headers)->assertCreated()->json('id');
    $asset = $this->postJson($base.'/packaging', ['name' => 'Gelas aset', 'unit' => 'pcs', 'minimum_stock' => '10', 'selling_price' => '0', 'is_asset' => true], $headers)->assertCreated()->json('id');
    $this->postJson($base.'/inventory/'.$ingredient.'/movements', ['direction' => 'in', 'quantity' => '2.0001', 'note' => 'Saldo uji', 'request_id' => str_repeat('a', 32)], $headers)->assertCreated();
    $archived = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'name' => 'Bahan arsip', 'kind' => 'ingredients', 'unit' => 'g', 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $foreign = DB::table('inventory_items')->insertGetId(['merchant_id' => $other, 'name' => 'Cabang lain', 'kind' => 'ingredients', 'unit' => 'g', 'created_at' => now(), 'updated_at' => now()]);
    $dashboard = '/api/v1/insights/'.$merchant.'/dashboard';
    $response = $this->getJson($dashboard, $headers)->assertOk()->assertJsonPath('low_stock_count', 1)->assertJsonPath('empty_stock_count', 1);
    expect(collect($response->json('stock_alerts'))->pluck('id')->all())->toContain($ingredient, $packaging)->not->toContain($asset, $archived, $foreign);
    $this->postJson($base.'/inventory/'.$ingredient.'/movements', ['direction' => 'in', 'quantity' => '0.0001', 'note' => 'Lewati batas', 'request_id' => str_repeat('b', 32)], $headers)->assertCreated();
    $this->getJson($dashboard, $headers)->assertOk()->assertJsonPath('low_stock_count', 0);
    $this->putJson($base.'/ingredients/'.$ingredient, ['name' => 'Garam minimum', 'unit' => 'g', 'minimum_stock' => '0.00001'], $headers)->assertUnprocessable();
});
