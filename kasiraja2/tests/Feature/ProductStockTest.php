<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('independent stock is consumed once and restored from the order snapshot', function (string $type) {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($owner)->withSession(['merchant_id' => $merchant]);
    $catalog = '/api/v1/catalog/'.$merchant;
    $category = $this->postJson($catalog.'/categories', ['name' => 'Stok mandiri', 'parent_id' => null], $headers)->assertCreated()->json('id');
    $payload = ['configuration' => noPackagingFixture(), 'name' => 'Produk stok mandiri', 'sku' => 'STOK-01', 'category_id' => $category, 'type' => $type, 'selling_price' => '15000', 'is_active' => true, 'opening_stock' => 5];
    $product = $this->postJson($catalog.'/products', $payload, $headers)->assertCreated()->assertJsonPath('stock_units', 50000)->json('id');
    $stock = $catalog.'/products/'.$product.'/stock';
    $item = $this->getJson($stock, $headers)->assertOk()->assertJsonPath('items.0.stock_units', 50000)->json('items.0.inventory_item_id');
    $this->putJson($catalog.'/products/'.$product, [...$payload, 'opening_stock' => 999], $headers)->assertOk()->assertJsonPath('stock_units', 50000);
    $this->getJson('/api/v1/operations/'.$merchant.'/recipe-options', $headers)->assertOk()->assertJsonCount(0, 'products');
    $this->putJson('/api/v1/operations/'.$merchant.'/recipe-books/'.$product, ['components' => []], $headers)->assertNotFound();
    // Leftover components from an older product type never consume ingredients.
    $ingredient = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'name' => 'Bahan lama', 'kind' => 'ingredients', 'unit' => 'g', 'stock_units' => 100000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('recipe_components')->insert(['merchant_id' => $merchant, 'product_id' => $product, 'inventory_item_id' => $ingredient, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson('/api/v1/cash/'.$merchant.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Uji stok', 'opening_amount' => '0'], $headers)->assertCreated();
    $sale = ['request_id' => str_repeat('b', 32), 'items' => [['product_id' => $product, 'quantity' => 2, 'addon_ids' => []]], 'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 3000000];
    $order = $this->postJson('/api/v1/pos/'.$merchant.'/checkout', $sale, $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/pos/'.$merchant.'/checkout', $sale, $headers)->assertOk()->assertJsonPath('id', $order);
    $this->assertDatabaseHas('inventory_items', ['id' => $item, 'stock_units' => 30000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $ingredient, 'stock_units' => 100000]);
    $this->postJson('/api/v1/pos/'.$merchant.'/checkout', [...$sale, 'request_id' => str_repeat('c', 32), 'items' => [['product_id' => $product, 'quantity' => 4, 'addon_ids' => []]], 'expected_total_minor' => 6000000], $headers)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 1);
    $this->deleteJson($catalog.'/products/'.$product, [], $headers)->assertNoContent();
    $refund = ['request_id' => str_repeat('d', 32), 'reason' => 'Pengembalian stok asli'];
    $this->postJson('/api/v1/pos/'.$merchant.'/orders/'.$order.'/reverse', $refund, $headers)->assertOk();
    $this->postJson('/api/v1/pos/'.$merchant.'/orders/'.$order.'/reverse', $refund, $headers)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $item, 'stock_units' => 50000]);
    expect(DB::table('inventory_movements')->where('inventory_item_id', $item)->count())->toBe(3);
})->with(['retail', 'service', 'bundle']);

test('variant stocks and manual movements are scoped validated and idempotent', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($owner)->withSession(['merchant_id' => $merchant]);
    $url = '/api/v1/catalog/'.$merchant;
    $category = $this->postJson($url.'/categories', ['name' => 'Stok varian', 'parent_id' => null], $headers)->assertCreated()->json('id');
    $payload = ['configuration' => noPackagingFixture(), 'name' => 'Ritel varian', 'sku' => 'VARSTOK', 'category_id' => $category, 'type' => 'retail', 'selling_price' => '10000', 'is_active' => true, 'has_variants' => true,
        'configuration' => ['variants' => [['name' => 'Kecil', 'sku' => 'VAR-S', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 2], ['name' => 'Besar', 'sku' => 'VAR-L', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 4]]]];
    $response = $this->postJson($url.'/products', $payload, $headers)->assertCreated()->assertJsonPath('stock_units', 60000);
    $product = $response->json('id');
    $variant = $response->json('configuration.variants.0.id');
    $stock = $url.'/products/'.$product.'/stock';
    $this->getJson($stock, $headers)->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.0.stock_units', 20000)->assertJsonPath('items.1.stock_units', 40000);
    $body = ['variant_id' => $variant, 'quantity' => '3', 'direction' => 'in', 'note' => 'Penerimaan baru', 'request_id' => str_repeat('e', 32)];
    $this->postJson($stock, $body, $headers)->assertCreated();
    $this->postJson($stock, $body, $headers)->assertOk();
    $this->postJson($stock, [...$body, 'quantity' => 4], $headers)->assertConflict();
    $this->postJson($stock, [...$body, 'quantity' => '1.5'], $headers)->assertUnprocessable();
    $this->postJson($stock, [...$body, 'variant_id' => null], $headers)->assertUnprocessable();
    $this->postJson($stock, [...$body, 'variant_id' => 999999], $headers)->assertUnprocessable();
    $this->getJson($stock, $headers)->assertOk()->assertJsonPath('items.0.stock_units', 50000)->assertJsonPath('items.1.stock_units', 40000);
    $this->putJson($url.'/products/'.$product, [...$payload, 'type' => 'recipe'], $headers)->assertUnprocessable();
    $this->postJson($url.'/products', ['configuration' => noPackagingFixture(), ...$payload, 'sku' => 'NONSTOK', 'type' => 'non_stock'], $headers)->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->getJson('/api/v1/catalog/'.$other.'/products/'.$product.'/stock', $headers)->assertNotFound();
    $this->actingAs($staff)->getJson($stock, $headers)->assertForbidden();
});
