<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->menuOwner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->menuMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->menuHeaders = ['Origin' => 'http://localhost'];
    $this->actingAs($this->menuOwner)->withSession(['merchant_id' => $this->menuMerchant]);
    $this->menuUrl = '/api/v1/menu-links/'.$this->menuMerchant;
    $catalog = '/api/v1/catalog/'.$this->menuMerchant;
    $category = $this->postJson($catalog.'/categories', ['name' => 'Kopi', 'parent_id' => null, 'sort_order' => 0, 'archived' => false], $this->menuHeaders)->assertCreated()->json('id');
    $this->menuProduct = $this->postJson($catalog.'/products', ['name' => 'Kopi publik', 'sku' => 'MENU-PUBLIK', 'category_id' => $category,
        'selling_price' => '20000.01', 'cost_price' => '5000', 'type' => 'retail', 'opening_stock' => 1000, 'is_active' => true], $this->menuHeaders)->assertCreated()->json('id');
});

test('published menu exposes only safe available catalogue fields and revocation invalidates its token', function () {
    $link = $this->postJson($this->menuUrl, ['label' => 'Menu umum', 'table_id' => null], $this->menuHeaders)->assertCreated()->json();
    $token = basename($link['url']);
    $record = DB::table('public_menu_links')->where('id', $link['id'])->first();
    expect($record->token_hash)->not->toBe($token);
    expect($record->token_ciphertext)->not->toBe($token);
    $this->getJson('/api/v1/menu/'.$token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('branch.name', 'Demo Pusat')->assertJsonPath('products.data.0.price_minor', 2000001)
        ->assertJsonMissingPath('products.data.0.cost_price')->assertJsonMissingPath('products.data.0.sku')->assertJsonMissingPath('branch.tenant_id');
    $this->get($link['qr_url'], $this->menuHeaders)->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);
    $this->app['auth']->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->getJson('/api/v1/menu/'.$token)->assertOk();
    $this->getJson('/api/v1/menu/'.$token.'?budget=20000')->assertOk()->assertJsonCount(0, 'products.data');
    $this->actingAs($this->menuOwner)->withSession(['merchant_id' => $this->menuMerchant]);
    $this->postJson($this->menuUrl.'/'.$link['id'].'/revoke', [], $this->menuHeaders)->assertOk();
    $this->getJson('/api/v1/menu/'.$token)->assertNotFound();
    $this->get($link['qr_url'], $this->menuHeaders)->assertNotFound();
});

test('archived tables, disabled products, and expired subscriptions do not publish menu data', function () {
    $table = $this->postJson('/api/v1/operations/'.$this->menuMerchant.'/tables', ['name' => 'Meja publik', 'capacity' => 2], $this->menuHeaders)->assertCreated()->json('id');
    $link = $this->postJson($this->menuUrl, ['label' => 'Menu meja', 'table_id' => $table], $this->menuHeaders)->assertCreated()->json();
    $url = '/api/v1/menu/'.basename($link['url']);
    $this->getJson($url)->assertOk()->assertJsonPath('table', 'Meja publik');
    DB::table('products')->where('id', $this->menuProduct)->update(['is_active' => false]);
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'products.data')->assertJsonCount(0, 'categories');
    DB::table('dining_tables')->where('id', $table)->update(['archived_at' => now()]);
    $this->getJson($url)->assertNotFound();
    DB::table('dining_tables')->where('id', $table)->update(['archived_at' => null]);
    DB::table('tenant_subscriptions')->update(['ends_at' => now()->subDay()]);
    $this->getJson($url)->assertNotFound();
});

test('management verifies branch permissions and rejects foreign table choices', function () {
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $table = DB::table('dining_tables')->insertGetId(['merchant_id' => $other, 'name' => 'Asing', 'capacity' => 2, 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson($this->menuUrl, ['label' => 'Asing', 'table_id' => $table], $this->menuHeaders)->assertUnprocessable();
    $this->getJson('/api/v1/menu-links/'.$other, $this->menuHeaders)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->postJson($this->menuUrl, ['label' => 'Tanpa izin'], $this->menuHeaders)->assertForbidden();
});

test('public photos require a valid link and a currently available product', function () {
    Storage::fake('local');
    $this->post('/api/v1/catalog/'.$this->menuMerchant.'/products/'.$this->menuProduct.'/photo', [
        'photo' => UploadedFile::fake()->image('menu.jpg', 200, 200),
    ], [...$this->menuHeaders, 'Accept' => 'application/json'])->assertOk();
    $link = $this->postJson($this->menuUrl, ['label' => 'Foto publik'], $this->menuHeaders)->assertCreated()->json();
    $token = basename($link['url']);
    $this->app['auth']->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->getJson('/api/v1/menu/'.$token)->assertOk()->assertJsonPath('products.data.0.thumbnail_url', '/api/v1/menu/'.$token.'/photos/'.$this->menuProduct);
    $this->get('/api/v1/menu/'.$token.'/photos/'.$this->menuProduct)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get('/api/v1/menu/'.str_repeat('0', 64).'/photos/'.$this->menuProduct)->assertNotFound();
    DB::table('products')->where('id', $this->menuProduct)->update(['is_active' => false]);
    $this->get('/api/v1/menu/'.$token.'/photos/'.$this->menuProduct)->assertNotFound();
    $this->getJson($this->menuUrl)->assertUnauthorized();
});

test('deleting a published menu hides it and invalidates its token without removing audit identity', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($owner)->withSession(['merchant_id' => $merchant]);
    $base = '/api/v1/menu-links/'.$merchant;
    $link = $this->postJson($base, ['label' => 'Menu hapus'], $headers)->assertCreated()->json();
    $token = basename($link['url']);
    $this->deleteJson('/api/v1/menu-links/'.$other.'/'.$link['id'], [], $headers)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->deleteJson($base.'/'.$link['id'], [], $headers)->assertForbidden();
    $this->actingAs($owner)->deleteJson($base.'/'.$link['id'], [], $headers)->assertNoContent();
    $this->getJson($base, $headers)->assertOk()->assertJsonCount(0, 'links.data');
    $this->getJson('/api/v1/menu/'.$token, $headers)->assertNotFound();
    $this->get($link['qr_url'], $headers)->assertNotFound();
    $this->assertDatabaseHas('public_menu_links', ['id' => $link['id'], 'label' => 'Menu hapus']);
});

test('single recommendation lookup only returns available products from the resolved store', function () {
    $link = $this->postJson($this->menuUrl, ['label' => 'Recommendation lookup'], $this->menuHeaders)->assertCreated()->json();
    $url = '/api/v1/menu/'.basename($link['url']);
    $this->getJson($url.'?product_id='.$this->menuProduct)->assertOk()->assertJsonCount(1, 'products.data')->assertJsonPath('products.data.0.id', $this->menuProduct);
    $this->getJson($url.'?product_id=999999')->assertOk()->assertJsonCount(0, 'products.data');
    $this->getJson($url.'?product_id=invalid')->assertUnprocessable()->assertJsonValidationErrors('product_id');
    DB::table('products')->where('id', $this->menuProduct)->update(['is_active' => false]);
    $this->getJson($url.'?product_id='.$this->menuProduct)->assertOk()->assertJsonCount(0, 'products.data');
});
