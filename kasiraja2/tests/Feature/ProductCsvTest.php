<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

test('CSV preview validates without saving and import commits the full valid batch once', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost', 'Accept' => 'application/json'];
    $catalog = "/api/v1/catalog/{$merchant}";
    $this->actingAs($admin);
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json();
    $columns = 'name,sku,barcode,description,category_code,category_name,subcategory_code,subcategory_name,selling_price,cost_price,type,is_active';
    $first = "Kopi,KA-001,0001,=formula,{$category['code']},Minuman,,,1200.50,,retail,1";
    $second = "Teh,KA-002,,,{$category['code']},Minuman,,,0,,retail,0";
    $file = fn (string $rows) => ['file' => UploadedFile::fake()->createWithContent('products.csv', "\xEF\xBB\xBF".$columns."\n".$rows)];

    $this->post($catalog.'/product-csv/preview', $file($first."\n".$second), $headers)->assertOk()
        ->assertJsonPath('can_import', true)->assertJsonMissingPath('rows.0.values');
    $this->assertDatabaseCount('products', 0);

    $invalid = str_replace($category['code'], 'OTHER-TENANT', $second);
    $this->post($catalog.'/product-csv/import', $file($first."\n".$invalid), $headers)
        ->assertUnprocessable()->assertJsonPath('rows.0.errors', [])->assertJsonPath('can_import', false);
    $this->assertDatabaseCount('products', 0);

    DB::table('subscription_plans')->update(['product_limit' => 1]);
    $this->post($catalog.'/product-csv/import', $file($first."\n".$second), $headers)
        ->assertUnprocessable()->assertJsonPath('quota_ok', false);
    $this->assertDatabaseCount('products', 0);
    DB::table('subscription_plans')->update(['product_limit' => 250]);

    $this->post($catalog.'/product-csv/import', $file($first."\n".$second), $headers)
        ->assertCreated()->assertJsonPath('imported', 2);
    $this->assertDatabaseHas('products', ['sku' => 'KA-001', 'barcode' => '0001', 'description' => '=formula']);
    $this->assertDatabaseHas('products', ['sku' => 'KA-002', 'is_active' => false]);
    $this->post($catalog.'/product-csv/import', $file($first), $headers)->assertUnprocessable();

    $export = $this->get($catalog.'/product-csv/export', $headers)->assertOk()->assertDownload('produk-kasiraja.csv')->streamedContent();
    expect($export)->toContain($columns, $category['code'], "'=formula");
    $this->get($catalog.'/product-csv/template', $headers)->assertOk()->assertDownload('template-produk.csv');
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->actingAs($staff)->get("/api/v1/catalog/{$center}/product-csv/export", $headers)->assertForbidden();
});

test('bulk pricing previews compare existing prices and stale previews never overwrite a newer change', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost', 'Accept' => 'application/json'];
    $catalog = "/api/v1/catalog/{$merchant}";
    $this->actingAs($owner);
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $product = [
        'name' => 'Kopi', 'sku' => 'AA', 'category_id' => $category, 'selling_price' => '100',
        'cost_price' => '50', 'type' => 'retail', 'is_active' => true,
    ];
    $id = $this->postJson($catalog.'/products', $product, $headers)->assertCreated()->json('id');
    $this->postJson($catalog.'/products', [...$product, 'name' => 'Teh', 'sku' => 'BB'], $headers)->assertCreated();
    $this->putJson($catalog.'/products/'.$id.'/branch', ['selling_price' => '150', 'is_available' => true], $headers)->assertNoContent();

    $columns = 'name,sku,barcode,description,category_code,category_name,subcategory_code,subcategory_name,selling_price,cost_price,type,is_active';
    $row = 'Ignored,aA,999,,unknown,,,,110.75,,,0';
    $other = ',BB,,,,,,,100,50,,';
    $file = fn (string $rows) => [
        'mode' => 'prices', 'file' => UploadedFile::fake()->createWithContent('prices.csv', $columns."\n".$rows),
    ];
    $url = $catalog.'/product-csv';
    DB::table('subscription_plans')->update(['product_limit' => 1]);

    $this->post($url.'/preview', $file($row."\n".str_replace('BB', 'UNKNOWN', $other)), $headers)->assertOk()
        ->assertJsonPath('can_import', false)->assertJsonPath('rows.1.errors.0', 'SKU tidak ditemukan di tenant ini.');
    $data = $this->post($url.'/preview', $file($row."\n".$other), $headers)->assertOk()
        ->assertJsonPath('can_import', true)->assertJsonPath('rows.0.changes.before.selling_price', '100.00')
        ->assertJsonPath('rows.0.changes.after.selling_price', '110.75')
        ->assertJsonPath('rows.0.changes.after.cost_price', '50.00')->json();
    $this->assertDatabaseHas('products', ['id' => $id, 'selling_price' => 100]);

    $this->putJson($catalog.'/products/'.$id, [...$product, 'selling_price' => '102.50', 'cost_price' => '51.25'], $headers)->assertOk();
    $this->post($url.'/import', $file($row."\n".$other), $headers)->assertUnprocessable()->assertJsonValidationErrors('preview_token');
    $latest = $this->post($url.'/import', [...$file($row."\n".$other), 'preview_token' => $data['preview_token']], $headers)
        ->assertConflict()->assertJsonPath('code', 'product_price_preview_changed')
        ->assertJsonPath('rows.0.changes.before.selling_price', '102.50')->json();
    $this->assertDatabaseHas('products', ['id' => $id, 'selling_price' => 102.5]);

    $this->post($url.'/import', [...$file($row."\n".$other), 'preview_token' => $latest['preview_token']], $headers)
        ->assertOk()->assertExactJson(['updated' => 1, 'unchanged' => 1]);
    $this->assertDatabaseHas('products', [
        'id' => $id, 'name' => 'Kopi', 'barcode' => null, 'category_id' => $category, 'is_active' => true,
        'selling_price' => 110.75, 'cost_price' => 51.25,
    ]);
    $this->getJson($catalog.'/products/'.$id, $headers)->assertOk()->assertJsonPath('effective_selling_price', '150.00');
});
