<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('operational master data is persisted and scoped to the authorized active merchant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = "/api/v1/operations/{$center}";

    $this->actingAs($staff)->withSession(['merchant_id' => $center])
        ->getJson($url.'/tables', $headers)->assertForbidden();
    $this->actingAs($owner)->withSession(['merchant_id' => $center]);
    $this->postJson($url.'/tables', ['name' => 'Meja uji', 'capacity' => 0], $headers)->assertUnprocessable();
    $table = $this->postJson($url.'/tables', ['name' => 'Meja uji', 'capacity' => 4, 'merchant_id' => $branch], $headers)
        ->assertCreated()->assertJsonPath('merchant_id', $center)->json('id');
    $this->putJson($url.'/tables/'.$table, ['name' => 'Meja uji baru', 'capacity' => 6], $headers)
        ->assertOk()->assertJsonPath('capacity', 6);
    $this->patchJson($url.'/tables/'.$table.'/archive', ['archived' => true], $headers)->assertOk();
    $this->getJson($url.'/tables?search=baru', $headers)->assertOk()->assertJsonCount(0, 'data');
    expect(DB::table('dining_tables')->where('id', $table)->value('archived_at'))->not->toBeNull();
    $this->patchJson($url.'/tables/'.$table.'/archive', ['archived' => false], $headers)->assertOk()->assertJsonPath('archived_at', null);

    $ingredient = $this->postJson($url.'/ingredients', ['name' => 'Tepung uji', 'unit' => 'g'], $headers)
        ->assertCreated()->json('id');
    $this->putJson($url.'/packaging/'.$ingredient, ['name' => 'Kotak uji', 'unit' => 'pcs'], $headers)->assertNotFound();
    $this->getJson($url.'/recipe-options', $headers)->assertOk()->assertJsonPath('inventory.0.id', $ingredient);
    $this->postJson($url.'/recipes', ['product_id' => 999999, 'inventory_item_id' => $ingredient, 'quantity' => 1], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('product_id');
    $category = $this->postJson("/api/v1/catalog/{$center}/categories", [
        'name' => 'Produk uji', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $product = $this->postJson("/api/v1/catalog/{$center}/products", [
        'name' => 'Roti uji', 'sku' => 'ROTI-UJI', 'category_id' => $category,
        'selling_price' => '9000', 'type' => 'recipe', 'is_active' => true,
    ], $headers)->assertCreated()->json('id');
    $component = ['product_id' => $product, 'inventory_item_id' => $ingredient, 'quantity' => '0.1250'];
    $recipe = $this->postJson($url.'/recipes', $component, $headers)->assertCreated()->json('id');
    $this->getJson($url.'/recipes?search=Roti', $headers)->assertOk()->assertJsonPath('data.0.inventory_name', 'Tepung uji');
    $this->postJson($url.'/recipes', $component, $headers)->assertUnprocessable()->assertJsonValidationErrors('inventory_item_id');
    $this->patchJson($url.'/ingredients/'.$ingredient.'/archive', ['archived' => true], $headers)->assertUnprocessable();
    $this->patchJson($url.'/recipes/'.$recipe.'/archive', ['archived' => true], $headers)->assertOk();
    $this->patchJson($url.'/ingredients/'.$ingredient.'/archive', ['archived' => true], $headers)->assertOk();
    $this->patchJson($url.'/recipes/'.$recipe.'/archive', ['archived' => false], $headers)->assertUnprocessable();

    $this->withSession(['merchant_id' => $branch])->getJson($url.'/tables', $headers)->assertOk();
    $this->actingAs(branchAdminFixture($branch));
    $this->getJson("/api/v1/operations/{$branch}/tables", $headers)->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson("/api/v1/operations/{$branch}/tables/{$table}/archive", ['archived' => true], $headers)->assertNotFound();
});

test('inventory adjustments preserve exact balances and cannot be replayed or applied to another branch', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $base = "/api/v1/operations/{$center}";
    $this->actingAs($owner)->withSession(['merchant_id' => $center]);

    $item = $this->postJson($base.'/packaging', ['name' => 'Kemasan uji', 'unit' => 'pcs'], $headers)
        ->assertCreated()->json('id');
    $url = $base.'/inventory/'.$item.'/movements';
    $receipt = ['direction' => 'in', 'quantity' => '2.0001', 'note' => 'Saldo awal', 'request_id' => str_repeat('a', 32)];
    $issue = ['direction' => 'out', 'quantity' => '0.0002', 'note' => 'Sampel', 'request_id' => str_repeat('b', 32)];
    $this->postJson($url, $receipt, $headers)->assertCreated()->assertJsonPath('balance_units', 20001);
    $this->postJson($url, $receipt, $headers)->assertOk()->assertJsonPath('balance_units', 20001);
    $this->postJson($url, [...$receipt, 'quantity' => '3'], $headers)->assertConflict();
    $this->postJson($url, $issue, $headers)->assertCreated()->assertJsonPath('balance_units', 19999);
    $this->postJson($url, [...$issue, 'quantity' => '2', 'request_id' => str_repeat('c', 32)], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.delta_units', -2);
    $this->getJson($base.'/packaging', $headers)->assertOk()->assertJsonPath('data.0.stock_units', 19999);
    $this->putJson($base.'/packaging/'.$item, ['name' => 'Kemasan uji', 'unit' => 'kg'], $headers)->assertUnprocessable();
    $this->patchJson($base.'/packaging/'.$item.'/archive', ['archived' => true], $headers)->assertOk();
    $this->postJson($url, [...$receipt, 'request_id' => str_repeat('d', 32)], $headers)->assertNotFound();
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(2, 'data');
    $this->withSession(['merchant_id' => $branch])->getJson("/api/v1/operations/{$branch}/inventory/{$item}/movements", $headers)->assertNotFound();
    $this->actingAs($staff)->withSession(['merchant_id' => $center])->getJson($url, $headers)->assertForbidden();
});

test('deleting customers removes active lookups while preserving historical data and branch boundaries', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($owner)->withSession(['merchant_id' => $merchant]);
    $base = '/api/v1/operations/'.$merchant;
    $id = $this->postJson($base.'/customers', ['name' => 'Pelanggan hapus', 'phone' => '08123'], $headers)->assertCreated()->json('id');
    $this->deleteJson('/api/v1/operations/'.$other.'/customers/'.$id, [], $headers)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->deleteJson($base.'/customers/'.$id, [], $headers)->assertForbidden();
    $this->actingAs($owner)->deleteJson($base.'/customers/'.$id, [], $headers)->assertNoContent();
    $this->getJson($base.'/customers', $headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/pos/'.$merchant.'/lookups', $headers)->assertOk()->assertJsonCount(0, 'customers');
    $this->assertDatabaseHas('customers', ['id' => $id, 'name' => 'Pelanggan hapus']);
    expect(DB::table('customers')->where('id', $id)->value('deleted_at'))->not->toBeNull();
    $this->putJson($base.'/customers/'.$id, ['name' => 'Kembalikan'], $headers)->assertNotFound();
});
