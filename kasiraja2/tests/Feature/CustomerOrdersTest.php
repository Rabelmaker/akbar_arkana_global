<?php

use App\Domains\Operations\FulfillmentPackaging;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaOperationalSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->qrOwner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->qrMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->qrHeaders = ['Origin' => 'http://localhost'];
    $this->actingAs($this->qrOwner)->withSession(['merchant_id' => $this->qrMerchant]);
    $catalog = '/api/v1/catalog/'.$this->qrMerchant;
    $category = $this->postJson($catalog.'/categories', ['name' => 'QR Uji', 'parent_id' => null, 'sort_order' => 0, 'archived' => false], $this->qrHeaders)->assertCreated()->json('id');
    $this->qrProduct = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Kopi QR', 'sku' => 'QR-KOPI', 'category_id' => $category,
        'selling_price' => '25000.01', 'type' => 'recipe', 'is_active' => true], $this->qrHeaders)->assertCreated()->json('id');
    $operations = '/api/v1/operations/'.$this->qrMerchant;
    $this->qrIngredient = $this->postJson($operations.'/ingredients', ['cost_price' => '0', 'name' => 'Kopi QR', 'unit' => 'g'], $this->qrHeaders)->assertCreated()->json('id');
    $this->postJson($operations.'/recipes', ['product_id' => $this->qrProduct, 'inventory_item_id' => $this->qrIngredient, 'quantity' => '18.0001'], $this->qrHeaders)->assertCreated();
    $this->postJson($operations.'/inventory/'.$this->qrIngredient.'/movements', ['request_id' => str_repeat('d', 32), 'direction' => 'in', 'quantity' => '100', 'note' => 'Awal'], $this->qrHeaders)->assertCreated();
    $link = $this->postJson('/api/v1/menu-links/'.$this->qrMerchant, ['label' => 'QR uji'], $this->qrHeaders)->assertCreated()->json();
    $this->qrUrl = '/api/v1/menu/'.basename($link['url']).'/orders';
    $this->qrInbox = '/api/v1/customer-orders/'.$this->qrMerchant;
    $this->qrBody = ['request_id' => str_repeat('a', 32), 'customer_name' => 'Nadia', 'expected_total_minor' => 5000002,
        'items' => [['product_id' => $this->qrProduct, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 2]]];
});

test('suspension stops new QR orders until the store resumes', function () {
    $tenant = DB::table('merchants')->where('id', $this->qrMerchant)->value('tenant_id');
    DB::table('tenants')->where('id', $tenant)->update(['suspended_at' => now()]);
    $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertForbidden()->assertJsonPath('code', 'TENANT_SUSPENDED');
    $this->assertDatabaseCount('sales_orders', 0);
    DB::table('tenants')->where('id', $tenant)->update(['suspended_at' => null]);
    $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated();
});

test('customer submissions are idempotent and reserve stock only when accepted by a cashier', function () {
    $created = $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated()->assertJsonPath('status', 'pending')->json();
    $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertOk()->assertJsonPath('id', $created['id']);
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->qrIngredient, 'stock_units' => 1000000]);
    $this->postJson($this->qrInbox.'/'.$created['id'].'/accept', ['expected_total_minor' => 5000002], $this->qrHeaders)->assertConflict();
    $this->postJson('/api/v1/cash/'.$this->qrMerchant.'/shifts', ['request_id' => str_repeat('b', 32), 'name' => 'Pagi', 'opening_amount' => '100000'], $this->qrHeaders)->assertCreated();
    $order = $this->postJson($this->qrInbox.'/'.$created['id'].'/accept', ['expected_total_minor' => 5000002], $this->qrHeaders)->assertOk()->assertJsonPath('status', 'accepted')->json('order_id');
    $this->postJson($this->qrInbox.'/'.$created['id'].'/accept', ['expected_total_minor' => 5000002], $this->qrHeaders)->assertOk()->assertJsonPath('order_id', $order);
    $this->assertDatabaseCount('sales_orders', 1);
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->qrIngredient, 'stock_units' => 639998]);
    $this->postJson('/api/v1/pos/'.$this->qrMerchant.'/orders/'.$order.'/pay', ['request_id' => str_repeat('c', 32), 'method' => 'transfer'], $this->qrHeaders)->assertOk();
    $link = DB::table('customer_order_requests')->where('id', $created['id'])->value('public_menu_link_id');
    $this->postJson('/api/v1/menu-links/'.$this->qrMerchant.'/'.$link.'/revoke', [], $this->qrHeaders)->assertOk();
    $this->getJson('/api/v1/customer-order-status/'.basename($created['tracking_url']))->assertOk()->assertJsonPath('payment_status', 'paid')->assertJsonMissingPath('cashier_name');
});

test('changed prices, unavailable stock and branch boundaries protect acceptance', function () {
    $created = $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated()->json();
    $this->postJson('/api/v1/cash/'.$this->qrMerchant.'/shifts', ['request_id' => str_repeat('b', 32), 'name' => 'Pagi', 'opening_amount' => '100000'], $this->qrHeaders)->assertCreated();
    DB::table('products')->where('id', $this->qrProduct)->update(['selling_price' => '30000.01']);
    $this->postJson($this->qrInbox.'/'.$created['id'].'/accept', ['expected_total_minor' => 5000002], $this->qrHeaders)->assertConflict()->assertJsonPath('total_minor', 6000002);
    DB::table('inventory_items')->where('id', $this->qrIngredient)->update(['stock_units' => 0]);
    $this->postJson($this->qrInbox.'/'.$created['id'].'/accept', ['expected_total_minor' => 6000002], $this->qrHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('customer_order_requests', ['id' => $created['id'], 'status' => 'pending']);
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/customer-orders/'.$other.'/'.$created['id'], $this->qrHeaders)->assertNotFound();
    $this->getJson('/api/v1/customer-order-status/'.str_repeat('0', 64))->assertNotFound();
});

test('rejected requests have no stock or money effect and public payload cannot forge prices', function () {
    $this->postJson($this->qrUrl, [...$this->qrBody, 'expected_total_minor' => 1], $this->qrHeaders)->assertConflict()->assertJsonPath('total_minor', 5000002)->assertJsonMissingPath('lines.0.sku');
    $this->postJson($this->qrUrl, [...$this->qrBody, 'items' => [[...$this->qrBody['items'][0], 'unit_minor' => 1]]], $this->qrHeaders)->assertUnprocessable();
    $created = $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated()->json();
    $this->postJson($this->qrInbox.'/'.$created['id'].'/reject', ['reason' => 'Menu habis'], $this->qrHeaders)->assertOk()->assertJsonPath('status', 'rejected');
    $this->getJson('/api/v1/customer-order-status/'.basename($created['tracking_url']))->assertOk()->assertJsonPath('rejection_reason', 'Menu habis');
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->qrIngredient, 'stock_units' => 1000000]);
});

test('operational demo seeder can run twice without duplicating transactions or resetting stock', function () {
    $this->seed(KasirAjaOperationalSeeder::class);
    $before = [];
    foreach (['sales_orders', 'cashflow_entries', 'customer_order_requests', 'public_menu_links', 'products'] as $table) {
        $before[$table] = DB::table($table)->count();
    }
    $inventory = DB::table('inventory_items')->pluck('stock_units', 'id')->all();
    $this->seed(KasirAjaOperationalSeeder::class);
    $this->seed(DatabaseSeeder::class);
    foreach ($before as $table => $count) {
        expect(DB::table($table)->count())->toBe($count);
    }
    expect(DB::table('inventory_items')->pluck('stock_units', 'id')->all())->toBe($inventory);
    $this->assertDatabaseHas('users', ['email' => 'demo.operasional@kasiraja.test', 'is_demo_account' => true]);
});

test('reading the public menu does not exhaust the separate order submission limit', function () {
    $menu = substr($this->qrUrl, 0, -7);
    foreach (range(1, 12) as $_) {
        $this->getJson($menu, $this->qrHeaders)->assertOk();
    }
    $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated();
});

test('public orders use automatic packaging before stock is consumed', function () {
    $ops = '/api/v1/operations/'.$this->qrMerchant;
    $cup = $this->postJson($ops.'/packaging', ['name' => 'Cup QR', 'unit' => 'pcs', 'cost_price' => '0', 'product_ids' => [$this->qrProduct]], $this->qrHeaders)->assertCreated()->json('id');
    $this->postJson($ops.'/inventory/'.$cup.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '1', 'note' => 'Awal cup'], $this->qrHeaders)->assertCreated();
    app(FulfillmentPackaging::class)->save($this->qrMerchant, $this->qrProduct, 0, fulfillmentFixture(null, $cup));
    $request = $this->postJson($this->qrUrl, $this->qrBody, $this->qrHeaders)->assertCreated()->json('id');
    $this->getJson($this->qrInbox.'/'.$request, $this->qrHeaders)->assertOk()->assertJsonPath('lines.0.packaging_options.0.id', $cup);
    $this->postJson('/api/v1/cash/'.$this->qrMerchant.'/shifts', ['request_id' => str_repeat('b', 32), 'name' => 'Pagi', 'opening_amount' => '100000'], $this->qrHeaders)->assertCreated();
    $accept = $this->qrInbox.'/'.$request.'/accept';
    $this->postJson($accept, ['expected_total_minor' => 5000002], $this->qrHeaders)->assertUnprocessable();
    $this->postJson($accept, ['expected_total_minor' => 5000002, 'packaging' => [$cup]], $this->qrHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->qrIngredient, 'stock_units' => 1000000]);
    $this->postJson($ops.'/inventory/'.$cup.'/movements', ['request_id' => str_repeat('f', 32), 'direction' => 'in', 'quantity' => '4', 'note' => 'Tambah cup'], $this->qrHeaders)->assertCreated();
    $this->postJson($accept, ['expected_total_minor' => 5000002, 'packaging' => [$cup]], $this->qrHeaders)->assertOk()->assertJsonPath('lines.0.packaging_name', 'Cup QR');
    $this->postJson($accept, ['expected_total_minor' => 5000002, 'packaging' => [$cup]], $this->qrHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 30000]);
});
