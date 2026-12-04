<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('catalog products preserve prices, validate classifications, and respect tenant access', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outside = User::factory()->create();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = "/api/v1/catalog/{$merchant}";
    $category = ['name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false];
    $this->actingAs($admin);
    $root = $this->postJson($url.'/categories', $category, $headers)->assertCreated()->json('id');
    $otherRoot = $this->postJson($url.'/categories', [...$category, 'name' => 'Makanan'], $headers)->assertCreated()->json('id');
    $child = $this->postJson($url.'/categories', [...$category, 'name' => 'Kopi', 'parent_id' => $root], $headers)->assertCreated()->json('id');
    $payload = [
        'name' => 'Kopi Uji', 'sku' => 'kopi-1', 'barcode' => '001122',
        'category_id' => $root, 'subcategory_id' => $child,
        'selling_price' => '12500.05', 'cost_price' => '4100.50', 'type' => 'retail', 'is_active' => true,
    ];

    $this->postJson($url.'/products', [...$payload, 'selling_price' => '12.001'], $headers)->assertUnprocessable();
    $this->postJson($url.'/products', [...$payload, 'category_id' => $otherRoot], $headers)->assertUnprocessable()
        ->assertJsonValidationErrors('subcategory_id');
    $product = $this->postJson($url.'/products', $payload, $headers)->assertCreated()
        ->assertJsonPath('sku', 'KOPI-1')->assertJsonPath('selling_price', '12500.05')
        ->assertJsonPath('cost_price', '4100.50')->assertJsonPath('subcategory_id', $child)->json('id');
    $this->assertDatabaseHas('products', ['id' => $product, 'category_id' => $child]);
    $this->postJson($url.'/products', $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('sku');
    $this->postJson($url.'/products', [...$payload, 'sku' => 'KOPI-2'], $headers)->assertUnprocessable()->assertJsonValidationErrors('barcode');
    $this->getJson($url.'/products?category_id='.$root.'&q=001122', $headers)->assertOk()->assertJsonCount(1, 'products');
    $this->getJson($url.'/products?category_id='.$otherRoot, $headers)->assertOk()->assertJsonCount(0, 'products');

    $this->putJson($url.'/categories/'.$root, [...$category, 'archived' => true], $headers)->assertOk();
    $this->getJson($url.'/products/'.$product, $headers)->assertOk()->assertJsonPath('classification_archived', true);
    $this->putJson($url.'/products/'.$product, [...$payload, 'name' => 'Kopi Baru'], $headers)->assertOk();
    $this->postJson($url.'/products', [...$payload, 'sku' => 'KOPI-2', 'barcode' => null], $headers)->assertUnprocessable()
        ->assertJsonValidationErrors('category_id');
    $this->putJson($url.'/products/'.$product, [...$payload, 'category_id' => $otherRoot, 'subcategory_id' => null, 'is_active' => false], $headers)
        ->assertOk()->assertJsonPath('subcategory_id', null)->assertJsonPath('is_active', false);

    DB::table('subscription_plans')->update(['product_limit' => 1]);
    $this->postJson($url.'/products', [...$payload, 'sku' => 'KOPI-2'], $headers)->assertConflict()
        ->assertJsonPath('code', 'tenant_product_quota_reached');
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->actingAs($staff)->getJson("/api/v1/catalog/{$center}/products", $headers)->assertForbidden();

    $foreign = $this->actingAs($outside)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Luar', 'merchant_name' => 'Merchant Luar', 'timezone' => 'Asia/Jakarta', 'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');
    $this->getJson($url.'/products', $headers)->assertNotFound();
    $this->getJson("/api/v1/catalog/{$foreign}/products/{$product}", $headers)->assertNotFound();
    $this->postJson("/api/v1/catalog/{$foreign}/products", $payload, $headers)->assertUnprocessable()
        ->assertJsonValidationErrors('category_id');
});
