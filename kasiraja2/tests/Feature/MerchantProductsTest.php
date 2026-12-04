<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('branch overrides preserve base data and affect only the active branch', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outsider = User::factory()->create();
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = "/api/v1/catalog/{$center}";

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $center], $headers)->assertOk();
    $category = $this->postJson($url.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $product = $this->postJson($url.'/products', [
        'name' => 'Kopi', 'sku' => 'KOPI', 'category_id' => $category,
        'selling_price' => '12000.25', 'type' => 'retail', 'is_active' => true,
    ], $headers)->assertCreated()->json('id');
    $path = $url.'/products/'.$product;
    $inherited = ['name' => 'Besar', 'sku' => 'KOPI-L', 'is_active' => true];
    $this->postJson($path.'/variants', $inherited, $headers)->assertCreated();
    $this->postJson($path.'/variants', [...$inherited, 'name' => 'Kecil', 'sku' => 'KOPI-S', 'selling_price' => '8500.50'], $headers)->assertCreated();
    $override = ['selling_price' => '14500.55', 'is_available' => false];
    $this->putJson($path.'/branch', $override, $headers)->assertNoContent();
    $this->getJson($path, $headers)->assertOk()
        ->assertJsonPath('selling_price', '12000.25')->assertJsonPath('effective_selling_price', '14500.55')
        ->assertJsonPath('effective_available', false);
    $this->getJson($url.'/products', $headers)->assertOk()->assertJsonPath('products.0.effective_available', false);
    $this->getJson($path.'/variants', $headers)->assertOk()
        ->assertJsonPath('variants.0.effective_selling_price', '14500.55')
        ->assertJsonPath('variants.0.effective_active', false)
        ->assertJsonPath('variants.1.effective_selling_price', '8500.50');

    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertNotFound();
    $this->actingAs(branchAdminFixture($branch));
    $this->putJson($path.'/branch', $override, $headers)->assertNotFound();
    $this->getJson("/api/v1/catalog/{$branch}/products/{$product}", $headers)->assertOk()
        ->assertJsonPath('effective_selling_price', '12000.25')->assertJsonPath('effective_available', true);
    $this->actingAs($staff)->putJson($path.'/branch', $override, $headers)->assertForbidden();

    $foreign = $this->actingAs($outsider)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Luar', 'merchant_name' => 'Merchant Luar', 'timezone' => 'Asia/Jakarta', 'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');
    $this->putJson("/api/v1/catalog/{$foreign}/products/{$product}/branch", $override, $headers)->assertNotFound();

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $center], $headers)->assertOk();
    $this->putJson($path.'/branch', ['selling_price' => null, 'is_available' => true], $headers)->assertNoContent();
    $this->assertDatabaseCount('merchant_products', 0);
    $this->getJson($path, $headers)->assertOk()->assertJsonPath('effective_selling_price', '12000.25')
        ->assertJsonPath('effective_available', true);
});
