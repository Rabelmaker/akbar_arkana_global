<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('variants inherit prices and share identifier uniqueness with their tenant catalog', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outsider = User::factory()->create();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = "/api/v1/catalog/{$merchant}";

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $merchant], $headers)->assertOk();
    $category = $this->postJson($url.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $base = [
        'name' => 'Kopi Uji', 'sku' => 'KOPI', 'barcode' => '0001', 'category_id' => $category,
        'selling_price' => '12000.50', 'cost_price' => '4000.25', 'type' => 'retail', 'is_active' => true,
    ];
    $first = $this->postJson($url.'/products', $base, $headers)->assertCreated()->json('id');
    $other = $this->postJson($url.'/products', [...$base, 'sku' => 'TEH', 'barcode' => null], $headers)->assertCreated()->json('id');
    $path = $url.'/products/'.$first.'/variants';
    $payload = ['name' => 'Besar', 'sku' => 'kopi-lg', 'barcode' => '0023', 'is_active' => true];

    $this->postJson($path, [...$payload, 'sku' => 'KOPI'], $headers)->assertUnprocessable()->assertJsonValidationErrors('sku');
    $this->postJson($path, [...$payload, 'barcode' => '0001'], $headers)->assertUnprocessable()->assertJsonValidationErrors('barcode');
    $variant = $this->postJson($path, $payload, $headers)->assertCreated()
        ->assertJsonPath('sku', 'KOPI-LG')
        ->assertJsonPath('selling_price', null)->assertJsonPath('effective_selling_price', '12000.50')
        ->assertJsonPath('effective_cost_price', '4000.25')->json('id');
    $this->postJson($path, [...$payload, 'name' => 'besar', 'sku' => 'BARU', 'barcode' => null], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->putJson($url.'/products/'.$other, [...$base, 'sku' => 'KOPI-LG', 'barcode' => null], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('sku');
    $this->putJson($url.'/products/'.$other.'/variants/'.$variant, $payload, $headers)->assertNotFound();

    $this->putJson($path.'/'.$variant, [...$payload, 'is_active' => false], $headers)->assertUnprocessable()->assertJsonValidationErrors('is_active');
    $this->putJson($url.'/products/'.$first, [...$base, 'has_variants' => false], $headers)->assertOk();
    $this->putJson($path.'/'.$variant, [...$payload, 'selling_price' => '0.00', 'is_active' => false], $headers)
        ->assertOk()->assertJsonPath('effective_selling_price', '0.00')->assertJsonPath('effective_active', false);
    $this->putJson($url.'/products/'.$first, [...$base, 'selling_price' => '15000.75', 'is_active' => false, 'has_variants' => false], $headers)->assertOk();
    $this->putJson($path.'/'.$variant, $payload, $headers)->assertOk()->assertJsonPath('is_active', true)
        ->assertJsonPath('effective_active', false)->assertJsonPath('effective_selling_price', '15000.75');

    $this->actingAs($staff)->getJson($path, $headers)->assertForbidden();
    $foreign = $this->actingAs($outsider)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Luar', 'merchant_name' => 'Merchant Luar', 'timezone' => 'Asia/Jakarta', 'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');
    $this->getJson("/api/v1/catalog/{$foreign}/products/{$first}/variants", $headers)->assertNotFound();

    DB::table('tenant_subscriptions')->where('tenant_id', DB::table('merchants')->where('id', $merchant)->value('tenant_id'))
        ->update(['ends_at' => now()->subMinute()]);
    $this->actingAs($admin)->putJson($path.'/'.$variant, $payload, $headers)->assertForbidden()
        ->assertJsonPath('code', 'product_catalog_inactive');
    $this->getJson($path, $headers)->assertOk()->assertJsonCount(1, 'variants');
});
