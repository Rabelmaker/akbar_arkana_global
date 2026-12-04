<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('two-tier categories are shared only within the active tenant and archive safely', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outside = User::factory()->create();
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $payload = ['name' => 'Minuman', 'name_en' => 'Beverages', 'parent_id' => null, 'sort_order' => 10, 'archived' => false];

    $foreignMerchant = $this->actingAs($outside)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Luar', 'merchant_name' => 'Merchant Luar', 'timezone' => 'Asia/Jakarta', 'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');
    $foreignUrl = "/api/v1/catalog/{$foreignMerchant}/categories";
    $foreign = $this->postJson($foreignUrl, $payload, $headers)->assertCreated()->json('id');

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $center], $headers)->assertOk();
    $url = "/api/v1/catalog/{$center}/categories";
    $root = $this->postJson($url, $payload, $headers)->assertCreated()->json();
    $this->postJson($url, [...$payload, 'name' => 'minuman'], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
    $child = [...$payload, 'name' => 'Kopi', 'name_en' => null, 'parent_id' => $root['id']];
    $childId = $this->postJson($url, $child, $headers)->assertCreated()->json('id');
    $this->postJson($url, [...$child, 'parent_id' => $childId], $headers)->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    $this->postJson($url, [...$child, 'parent_id' => $foreign], $headers)->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    $this->putJson($url.'/'.$root['id'], [...$payload, 'parent_id' => $root['id']], $headers)->assertUnprocessable();
    $otherRoot = $this->postJson($url, [...$payload, 'name' => 'Makanan'], $headers)->assertCreated()->json('id');
    $this->putJson($url.'/'.$root['id'], [...$payload, 'parent_id' => $otherRoot], $headers)->assertUnprocessable();
    $this->putJson($url.'/'.$foreign, $payload, $headers)->assertNotFound();

    $this->actingAs($staff)->getJson($url, $headers)->assertOk()->assertJsonPath('can_manage', false);
    $this->postJson($url, $payload, $headers)->assertForbidden();
    $this->actingAs($admin)->putJson($url.'/'.$root['id'], [...$payload, 'archived' => true], $headers)
        ->assertOk()->assertJsonPath('code', $root['code']);
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(1, 'categories');
    $this->getJson($url.'?include_archived=1', $headers)->assertOk()->assertJsonCount(3, 'categories');
    $this->actingAs($staff)->getJson($url.'?include_archived=1', $headers)->assertOk()->assertJsonCount(1, 'categories');

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertNotFound();
    $this->actingAs(branchAdminFixture($branch));
    $this->getJson($url, $headers)->assertNotFound();
    $branchUrl = "/api/v1/catalog/{$branch}/categories";
    $this->putJson($branchUrl.'/'.$root['id'], $payload, $headers)->assertOk()->assertJsonPath('code', $root['code']);
    $this->getJson($branchUrl, $headers)->assertOk()->assertJsonCount(3, 'categories');

    $this->actingAs($outside)->getJson($foreignUrl, $headers)->assertOk()->assertJsonCount(1, 'categories');
    $this->assertDatabaseHas('product_categories', ['id' => $childId, 'parent_id' => $root['id']]);
});

test('simplified category forms keep translations when unchanged and clear stale translations after rename', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $admin = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->actingAs($admin)->withHeaders(['Origin' => 'http://localhost']);
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch])->assertOk();
    $url = '/api/v1/catalog/'.$branch.'/categories';
    $id = $this->postJson($url, ['name' => 'Minuman', 'parent_id' => null])->assertCreated()->assertJsonPath('sort_order', 0)->assertJsonPath('name_en', null)->json('id');
    DB::table('product_categories')->where('id', $id)->update(['name_en' => 'Beverages']);
    $this->putJson($url.'/'.$id, ['name' => 'Minuman', 'parent_id' => null])->assertOk()->assertJsonPath('name_en', 'Beverages');
    $this->putJson($url.'/'.$id, ['name' => 'Makanan', 'parent_id' => null])->assertOk()->assertJsonPath('name_en', null);
    $child = $this->postJson($url, ['name' => 'Roti', 'parent_id' => $id])->assertCreated()->json('id');
    $this->deleteJson($url.'/'.$id)->assertConflict();
    $this->deleteJson($url.'/'.$child)->assertNoContent();
    $this->deleteJson($url.'/'.$id)->assertNoContent();
    $this->assertDatabaseMissing('product_categories', ['id' => $id]);
    $this->assertDatabaseMissing('product_categories', ['id' => $child]);
});

test('category deletion rejects referenced data guests staff foreign tenants and wrong branch context', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $url = '/api/v1/catalog/'.$branch.'/categories';
    $this->deleteJson($url.'/1')->assertUnauthorized();
    $admin = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->actingAs($admin)->withHeaders(['Origin' => 'http://localhost']);
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch])->assertOk();
    $id = $this->postJson($url, ['name' => 'Minuman', 'parent_id' => null])->assertCreated()->json('id');
    $child = $this->postJson($url, ['name' => 'Kopi', 'parent_id' => $id])->assertCreated()->json('id');
    $product = $this->postJson('/api/v1/catalog/'.$branch.'/products', ['name' => 'Kopi uji', 'sku' => 'DELETE-QA', 'category_id' => $id, 'subcategory_id' => $child, 'selling_price' => '12000', 'type' => 'retail', 'is_active' => true])->assertCreated()->json('id');
    $this->deleteJson($url.'/'.$child)->assertConflict();
    $this->assertDatabaseHas('products', ['id' => $product, 'category_id' => $child]);
    $this->deleteJson('/api/v1/catalog/'.$other.'/categories/'.$child)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->deleteJson($url.'/'.$child)->assertForbidden();
    $alien = User::factory()->create();
    $foreign = $this->actingAs($alien)->postJson('/api/v1/onboarding', ['tenant_name' => 'Asing', 'merchant_name' => 'Asing', 'timezone' => 'Asia/Jakarta', 'locale' => 'id'])->assertCreated()->json('merchant_id');
    $this->deleteJson('/api/v1/catalog/'.$foreign.'/categories/'.$child)->assertNotFound();
    $this->assertDatabaseHas('product_categories', ['id' => $child]);
});
