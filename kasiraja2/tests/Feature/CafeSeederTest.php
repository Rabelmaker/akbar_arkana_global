<?php

use App\Domains\Catalog\ProductPhotoFiles;
use App\Domains\Operations\SaleCatalog;
use App\Domains\Operations\SalePricing;
use App\Domains\Operations\SaleStock;
use App\Models\User;
use Database\Seeders\KasirAjaCafeSeeder;
use Database\Seeders\KasirAjaOperationalSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('cafe fixture provides fifty photographed products and preserves demo edits when reseeded', function () {
    Storage::fake('local');
    $this->seed(KasirAjaCafeSeeder::class);
    $tenant = DB::table('tenants')->where('name', 'KasirAja Demo')->value('id');
    $products = DB::table('products')->where('tenant_id', $tenant)->where('sku', 'like', 'CF50-%')->get();
    expect($products)->toHaveCount(50);
    $this->assertDatabaseCount('product_photos', 50);
    foreach ($products as $product) {
        Storage::disk('local')->assertExists(ProductPhotoFiles::path($tenant, $product->id, $product->photo_key, 'thumb'));
        Storage::disk('local')->assertExists(ProductPhotoFiles::path($tenant, $product->id, $product->photo_key, 'large'));
    }
    expect($products->pluck('type')->unique()->sort()->values()->all())->toBe(['bundle', 'recipe', 'retail', 'service']);
    $this->assertDatabaseHas('products', ['sku' => 'CF50-19', 'is_active' => false]);
    $this->assertDatabaseHas('product_variants', ['sku' => 'CF50-03-V1', 'custom_configuration' => false]);
    $this->assertDatabaseHas('product_variants', ['sku' => 'CF50-03-V3', 'custom_configuration' => true]);
    $this->assertDatabaseHas('product_variants', ['sku' => 'CF50-03-V4', 'is_active' => false]);
    $inventory = DB::table('inventory_items')->first();
    $movements = DB::table('inventory_movements')->count();
    $recipes = DB::table('recipe_components')->count();
    $prices = DB::table('product_packaging')->count();
    DB::table('products')->where('id', $products[0]->id)->update(['selling_price' => '19400.25']);
    DB::table('inventory_items')->where('id', $inventory->id)->update(['stock_units' => 12345]);
    $this->seed(KasirAjaCafeSeeder::class);
    $this->assertDatabaseCount('products', 50);
    $this->assertDatabaseCount('product_photos', 50);
    $this->assertDatabaseCount('inventory_movements', $movements);
    $this->assertDatabaseCount('recipe_components', $recipes);
    $this->assertDatabaseCount('product_packaging', $prices);
    $this->assertDatabaseHas('products', ['id' => $products[0]->id, 'selling_price' => '19400.25', 'photo_key' => $products[0]->photo_key]);
    $this->assertDatabaseHas('inventory_items', ['id' => $inventory->id, 'stock_units' => 12345]);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = '/api/v1/catalog/'.$branch.'/products';
    $this->actingAs($owner)->withSession(['merchant_id' => $branch]);
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(10, 'products')->assertJsonPath('last_page', 5);
    $this->getJson($url.'?per_page=25&page=2', $headers)->assertOk()->assertJsonCount(25, 'products')->assertJsonPath('page', 2)->assertJsonPath('last_page', 2);
    $this->getJson($url.'?per_page=100&has_variants=1', $headers)->assertOk()->assertJsonCount(18, 'products');
    $this->getJson($url.'?per_page=99999', $headers)->assertUnprocessable()->assertJsonValidationErrors('per_page');

});

test('cafe recipes packaging variants and tool addons form usable sales with correct quantities', function () {
    Storage::fake('local');
    $this->seed(KasirAjaCafeSeeder::class);
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->first();
    $tenant = $branch->tenant_id;
    $product = fn (string $code) => (int) DB::table('products')->where('tenant_id', $tenant)->where('sku', $code)->value('id');
    $inventory = DB::table('inventory_items')->where('merchant_id', $branch->id)->get()->keyBy('name');
    $addon = fn (string $name) => (int) DB::table('addon_options')->where('tenant_id', $tenant)->where('name', $name)->value('id');
    $pricing = app(SalePricing::class);
    $meal = $pricing->prepare($tenant, $branch->id, [['product_id' => $product('CF50-26'), 'quantity' => 2,
        'packaging_id' => $inventory['Paper bowl']->id, 'addon_ids' => [$addon('Telur ekstra'), $addon('Tanpa sambal tambahan'), $addon('Tambah hand glove')]]]);
    expect($meal['total'])->toBe(8900000);
    $usage = $meal['stock'];
    expect($usage[$inventory['Telur ayam']->id])->toBe(40000)
        ->and($usage[$inventory['Nasi matang']->id])->toBe(4000000)
        ->and($usage[$inventory['Hand glove plastik']->id])->toBe(20000);
    $regular = DB::table('product_variants')->where('sku', 'CF50-03-V1')->value('id');
    $large = DB::table('product_variants')->where('sku', 'CF50-03-V3')->value('id');
    $drink = ['product_id' => $product('CF50-03'), 'variant_id' => $regular, 'quantity' => 1, 'addon_ids' => []];
    expect($pricing->prepare($tenant, $branch->id, [[...$drink, 'packaging_id' => $inventory['Cup M']->id]])['total'])->toBe(2400000);
    expect($pricing->prepare($tenant, $branch->id, [[...$drink, 'variant_id' => $large, 'packaging_id' => $inventory['Cup L']->id]])['total'])->toBe(2950000);
    $dineIn = $pricing->prepare($tenant, $branch->id, [[...$drink, 'packaging_id' => $inventory['Gelas kaca']->id]], fulfillment: 'dine_in');
    expect($dineIn['total'])->toBe(2200000)
        ->and(array_keys($dineIn['stock']))->not->toContain($inventory['Gelas kaca']->id);
    expect(app(SaleCatalog::class)->available($tenant, $branch->id)->where('products.id', $product('CF50-19'))->exists())->toBeFalse();
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->actingAs($owner)->withSession(['merchant_id' => $branch->id])->getJson('/api/v1/catalog/'.$branch->id.'/products/'.$product('CF50-26'), ['Origin' => 'http://localhost'])->assertOk()->assertJsonPath('name', 'Nasi Goreng Kampung');
});

test('retiring legacy demo masters keeps transaction snapshots refundable and leaves other tenants untouched', function () {
    Storage::fake('local');
    $this->seed(KasirAjaOperationalSeeder::class);
    $order = DB::table('sales_orders')->orderBy('id')->firstOrFail();
    $orders = DB::table('sales_orders')->count();
    $lines = DB::table('sales_order_lines')->count();
    $ledger = DB::table('cashflow_entries')->count();
    $other = User::factory()->create();
    $tenant = DB::table('tenants')->insertGetId(['owner_id' => $other->id, 'name' => 'Bisnis lain', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    $merchant = DB::table('merchants')->insertGetId(['tenant_id' => $tenant, 'name' => 'Cabang lain', 'timezone' => 'Asia/Jakarta', 'created_at' => now(), 'updated_at' => now()]);
    $untouched = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'name' => 'Kafe · Bahan milik bisnis lain', 'kind' => 'ingredients', 'unit' => 'g', 'note' => 'Fixture CF50; sentinel', 'created_at' => now(), 'updated_at' => now()]);
    $this->seed(KasirAjaCafeSeeder::class);
    $this->assertDatabaseCount('sales_orders', $orders);
    $this->assertDatabaseCount('sales_order_lines', $lines);
    $this->assertDatabaseCount('cashflow_entries', $ledger);
    expect(DB::table('products')->where('sku', 'like', 'DEMO-%')->whereNull('deleted_at')->count())->toBe(0);
    $this->assertDatabaseHas('inventory_items', ['id' => $untouched, 'name' => 'Kafe · Bahan milik bisnis lain', 'archived_at' => null]);
    $snapshot = json_decode($order->stock_snapshot, true, flags: JSON_THROW_ON_ERROR);
    $item = (int) array_key_first($snapshot);
    $before = DB::table('inventory_items')->where('id', $item)->firstOrFail();
    expect($before->archived_at)->not->toBeNull();
    app(SaleStock::class)->apply($order->merchant_id, $order->user_id, $order->id, $snapshot, true);
    expect((int) DB::table('inventory_items')->where('id', $item)->value('stock_units'))->toBe((int) $before->stock_units + $snapshot[$item]);
});
