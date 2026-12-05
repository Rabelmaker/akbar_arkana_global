<?php

use App\Domains\Operations\FulfillmentPackaging;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->posOwner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->posStaff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->posMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->posHeaders = ['Origin' => 'http://localhost'];
    $this->actingAs($this->posOwner)->withSession(['merchant_id' => $this->posMerchant]);
    $catalog = "/api/v1/catalog/{$this->posMerchant}";
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman uji', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $this->posHeaders)->assertCreated()->json('id');
    $this->posProduct = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(),
        'name' => 'Kopi uji', 'sku' => 'POS-KOPI', 'category_id' => $category,
        'selling_price' => '25000.01', 'cost_price' => '10000', 'type' => 'recipe', 'is_active' => true,
    ], $this->posHeaders)->assertCreated()->json('id');
    $operations = "/api/v1/operations/{$this->posMerchant}";
    $this->posIngredient = $this->postJson($operations.'/ingredients', ['cost_price' => '0',
        'name' => 'Biji kopi uji', 'unit' => 'g',
    ], $this->posHeaders)->assertCreated()->json('id');
    $this->postJson($operations.'/recipes', [
        'product_id' => $this->posProduct, 'inventory_item_id' => $this->posIngredient, 'quantity' => '18.0001',
    ], $this->posHeaders)->assertCreated();
    $this->postJson($operations.'/inventory/'.$this->posIngredient.'/movements', [
        'request_id' => str_repeat('f', 32), 'direction' => 'in', 'quantity' => '100', 'note' => 'Saldo awal',
    ], $this->posHeaders)->assertCreated();
    $this->posUrl = "/api/v1/pos/{$this->posMerchant}";
    $this->posCash = "/api/v1/cash/{$this->posMerchant}";
    $this->posShift = $this->postJson($this->posCash.'/shifts', [
        'request_id' => str_repeat('a', 32), 'name' => 'Pagi', 'opening_amount' => '100000',
    ], $this->posHeaders)->assertCreated()->json('id');
    $this->posPayload = [
        'request_id' => str_repeat('a', 32),
        'items' => [['product_id' => $this->posProduct, 'variant_id' => null, 'quantity' => 2, 'addon_ids' => []]],
        'method' => 'cash', 'paid' => true, 'received_amount' => '60000', 'expected_total_minor' => 5000002,
    ];
});

test('checkout uses server prices and records stock and cash once', function () {
    $order = $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)
        ->assertCreated()->assertJsonPath('total_minor', 5000002)->assertJsonPath('change_minor', 999998)->json('id');
    $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)->assertOk()->assertJsonPath('id', $order);
    $this->assertDatabaseCount('sales_orders', 1);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 639998]);
    $this->assertDatabaseHas('cashflow_entries', ['order_id' => $order, 'source' => 'sale', 'amount_minor' => 5000002]);
    $this->getJson($this->posCash.'/shifts/'.$this->posShift, $this->posHeaders)->assertOk()->assertJsonPath('summary.expected_cash_minor', 15000002);
    $entry = DB::table('cashflow_entries')->where('order_id', $order)->value('id');
    $this->postJson($this->posCash.'/entries/'.$entry.'/void', [
        'request_id' => str_repeat('c', 32), 'reason' => 'Uji',
    ], $this->posHeaders)->assertConflict();
    $this->postJson($this->posUrl.'/checkout', [
        ...$this->posPayload, 'items' => [[...$this->posPayload['items'][0], 'quantity' => 3]],
    ], $this->posHeaders)->assertConflict();
    $this->postJson($this->posUrl.'/checkout', [
        ...$this->posPayload, 'items' => [[...$this->posPayload['items'][0], 'unit_price' => 1]],
    ], $this->posHeaders)->assertUnprocessable();
});

test('a failed checkout rolls back order lines, money and stock', function () {
    $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'received_amount' => '1'], $this->posHeaders)
        ->assertUnprocessable()->assertJsonValidationErrors('received_amount');
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseCount('sales_order_lines', 0);
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
    $this->postJson($this->posUrl.'/checkout', [
        ...$this->posPayload, 'items' => [[...$this->posPayload['items'][0], 'quantity' => 10]], 'expected_total_minor' => 25000010,
    ], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 0);
});

test('pending orders can be paid in a later shift and fully refunded with their original stock snapshot', function () {
    $order = $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'paid' => false], $this->posHeaders)
        ->assertCreated()->assertJsonPath('payment_status', 'pending')->json('id');
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->postJson($this->posCash.'/shifts/'.$this->posShift.'/close', [
        'request_id' => str_repeat('b', 32), 'actual_amount' => '100000',
        'next_shift' => ['name' => 'Siang', 'opening_amount' => '0'],
    ], $this->posHeaders)->assertOk();
    $payment = ['request_id' => str_repeat('c', 32), 'method' => 'transfer'];
    $this->postJson($this->posUrl.'/orders/'.$order.'/pay', $payment, $this->posHeaders)->assertOk()->assertJsonPath('payment_status', 'paid');
    $this->postJson($this->posUrl.'/orders/'.$order.'/pay', $payment, $this->posHeaders)->assertOk();
    DB::table('recipe_components')->where('product_id', $this->posProduct)->update(['quantity' => '50']);
    $refund = ['request_id' => str_repeat('d', 32), 'reason' => 'Pengembalian penuh uji'];
    $this->postJson($this->posUrl.'/orders/'.$order.'/reverse', $refund, $this->posHeaders)->assertOk()->assertJsonPath('payment_status', 'refunded');
    $this->postJson($this->posUrl.'/orders/'.$order.'/reverse', $refund, $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
    $this->assertDatabaseCount('cashflow_entries', 2);
    $this->getJson($this->posCash.'/shifts/'.$this->posShift, $this->posHeaders)->assertOk()->assertJsonPath('summary.income_minor', 0);
});

test('variants and add-ons are scoped and optional prices preserve explicit zero', function () {
    $catalog = "/api/v1/catalog/{$this->posMerchant}";
    $variant = $this->postJson($catalog.'/products/'.$this->posProduct.'/variants', [
        'name' => 'Promo', 'sku' => 'POS-ZERO', 'selling_price' => '0', 'cost_price' => null, 'is_active' => true,
    ], $this->posHeaders)->assertCreated()->json('id');
    $group = $this->postJson($catalog.'/addon-groups', [
        'name' => 'Topping', 'min_selections' => 1, 'max_selections' => 1, 'is_active' => true,
        'options' => [['name' => 'Espresso', 'price_delta' => '5000.05', 'is_active' => true]],
    ], $this->posHeaders)->assertCreated()->json();
    $this->putJson($catalog.'/products/'.$this->posProduct.'/addon-groups', ['group_ids' => [$group['id']]], $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)->assertUnprocessable();
    $line = ['product_id' => $this->posProduct, 'variant_id' => $variant, 'quantity' => 1, 'addon_ids' => [$group['options'][0]['id']]];
    $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'items' => [$line, $line], 'expected_total_minor' => 1000010], $this->posHeaders)
        ->assertCreated()->assertJsonPath('total_minor', 1000010)->assertJsonPath('lines.0.variant_name', 'Promo');
    $this->actingAs($this->posStaff)->getJson($this->posUrl.'/catalog', $this->posHeaders)->assertOk()
        ->assertJsonPath('products.data.0.price_minor', 0)->assertJsonMissingPath('products.data.0.cost_price');
    $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'request_id' => str_repeat('b', 32)], $this->posHeaders)->assertConflict();
});

test('changed prices require the cashier to confirm the recalculated total', function () {
    DB::table('products')->where('id', $this->posProduct)->update(['selling_price' => '30000.01']);
    $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)
        ->assertConflict()->assertJsonPath('code', 'sale_price_changed')->assertJsonPath('total_minor', 6000002);
    $this->assertDatabaseCount('sales_orders', 0);
    $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'expected_total_minor' => 6000002, 'received_amount' => '70000'], $this->posHeaders)
        ->assertCreated()->assertJsonPath('total_minor', 6000002);
});

test('orders, lookups and refunds enforce the verified branch and role', function () {
    $order = $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)->assertCreated()->json('id');
    $otherMerchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/pos/'.$otherMerchant.'/catalog', $this->posHeaders)->assertNotFound();
    $this->getJson('/api/v1/pos/'.$otherMerchant.'/lookups', $this->posHeaders)->assertNotFound();
    $this->getJson('/api/v1/pos/'.$otherMerchant.'/orders/'.$order, $this->posHeaders)->assertNotFound();
    $this->actingAs($this->posStaff)->postJson($this->posUrl.'/orders/'.$order.'/reverse', [
        'request_id' => str_repeat('e', 32), 'reason' => 'Refund tanpa izin',
    ], $this->posHeaders)->assertForbidden();
    $this->assertDatabaseHas('sales_orders', ['id' => $order, 'payment_status' => 'paid']);
    $this->assertDatabaseCount('cashflow_entries', 1);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 639998]);
});

test('automatic POS fulfillment packaging consumes disposable stock and never consumes reusable assets', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $cup = $this->postJson($ops.'/packaging', ['name' => 'Cup', 'unit' => 'pcs', 'cost_price' => '2'], $this->posHeaders)->assertCreated()->json('id');
    $glass = $this->postJson($ops.'/packaging', ['name' => 'Glass', 'unit' => 'pcs', 'is_asset' => true], $this->posHeaders)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $cup)->update(['stock_units' => 100000]);
    app(FulfillmentPackaging::class)->save($this->posMerchant, $this->posProduct, 0, fulfillmentFixture($glass, $cup));
    $this->getJson($this->posUrl.'/catalog?fulfillment=takeaway', $this->posHeaders)->assertOk()->assertJsonCount(1, 'products.data.0.packaging');
    $body = [...$this->posPayload, 'fulfillment' => 'takeaway', 'items' => [[...$this->posPayload['items'][0], 'packaging_id' => $glass]]];
    $id = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->assertJsonPath('lines.0.packaging_name', 'Cup')->json('id');
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 80000]);
    $this->postJson($this->posUrl.'/orders/'.$id.'/reverse', ['reason' => 'Refund', 'request_id' => str_repeat('f', 32)], $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 100000]);
    $body['request_id'] = str_repeat('b', 32);
    $body['fulfillment'] = 'dine_in';
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->assertJsonPath('lines.0.packaging_is_asset', true);
    $this->assertDatabaseHas('inventory_items', ['id' => $glass, 'stock_units' => 0]);
    $this->deleteJson($ops.'/packaging/'.$glass, [], $this->posHeaders)->assertConflict();
});

test('recipes save multiple ingredients per portion atomically and reject packaging as an ingredient', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $egg = $this->postJson($ops.'/ingredients', ['cost_price' => '0', 'name' => 'Telur', 'unit' => 'butir'], $this->posHeaders)->assertCreated()->json('id');
    $this->postJson($ops.'/ingredients', ['cost_price' => '0', 'name' => 'Invalid', 'unit' => 'sebarang'], $this->posHeaders)->assertUnprocessable();
    $this->getJson($ops.'/recipe-options', $this->posHeaders)->assertOk()->assertJsonFragment(['code' => 'g', 'name' => 'Gram']);
    $url = $ops.'/recipe-books/'.$this->posProduct;
    $components = [['inventory_item_id' => $this->posIngredient, 'quantity' => '12.5000'], ['inventory_item_id' => $egg, 'quantity' => '1']];
    $this->putJson($url, ['components' => $components], $this->posHeaders)->assertOk();
    $this->getJson($url, $this->posHeaders)->assertOk()->assertJsonCount(2, 'components');
    $this->putJson($url, ['components' => [[...$components[0], 'archived_at' => now()->toDateTimeString()]]], $this->posHeaders)->assertUnprocessable();
    $this->getJson($ops.'/recipe-books', $this->posHeaders)->assertOk()->assertJsonCount(2, 'data.0.components');
    $this->putJson($url, ['components' => [...$components, $components[0]]], $this->posHeaders)->assertUnprocessable();
    expect(DB::table('recipe_components')->where('product_id', $this->posProduct)->count())->toBe(2);
    $package = $this->postJson($ops.'/packaging', ['name' => 'Cup', 'unit' => 'pcs'], $this->posHeaders)->assertCreated()->json('id');
    $this->putJson($url, ['components' => [['inventory_item_id' => $package, 'quantity' => '1']]], $this->posHeaders)->assertUnprocessable();
    $this->deleteJson($ops.'/ingredients/'.$egg, [], $this->posHeaders)->assertConflict();
    $this->postJson($ops.'/inventory/'.$egg.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '10', 'note' => 'Catatan telur'], $this->posHeaders)->assertCreated();
    $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)->assertCreated();
    $this->assertDatabaseHas('inventory_items', ['id' => $egg, 'stock_units' => 80000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 750000]);
    $this->deleteJson($ops.'/packaging/'.$package, [], $this->posHeaders)->assertNoContent();
    $this->actingAs($this->posStaff)->putJson($url, ['components' => []], $this->posHeaders)->assertForbidden();
});

test('variant automatic packaging and addons preserve their original combined stock through refund', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $cup = $this->postJson($ops.'/packaging', ['name' => 'Cup L', 'unit' => 'pcs', 'cost_price' => '2', 'selling_price' => '5'], $this->posHeaders)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $cup)->update(['stock_units' => 100000]);
    $addon = $this->postJson($catalog.'/addon-groups', ['name' => 'Shot', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true, 'options' => [['name' => 'Extra', 'price_delta' => '1500.25', 'is_active' => true, 'components' => [['inventory_item_id' => $this->posIngredient, 'quantity' => '2.5']]]]], $this->posHeaders)->assertCreated()->json();
    $base = DB::table('products')->where('id', $this->posProduct)->first();
    $saved = $this->putJson($catalog.'/products/'.$this->posProduct, ['name' => $base->name, 'sku' => $base->sku, 'category_id' => $base->category_id, 'selling_price' => '25000.01', 'type' => 'recipe', 'is_active' => true, 'has_variants' => true, 'configuration' => ['packaging' => fulfillmentFixture(null, null), 'group_ids' => [$addon['id']], 'variants' => [['name' => 'Large', 'sku' => 'LARGE-FIX', 'selling_price' => '28000.15', 'custom_configuration' => true, 'is_active' => true, 'packaging' => fulfillmentFixture(null, $cup, false)]]]], $this->posHeaders)->assertOk()->json('configuration');
    $items = [[...$this->posPayload['items'][0], 'variant_id' => $saved['variants'][0]['id'], 'addon_ids' => [$addon['options'][0]['id']]]];
    $q = $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 5901080)->json();
    $body = [...$this->posPayload, 'items' => $items, 'expected_total_minor' => $q['total_minor']];
    $id = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 80000]);
    DB::table('addon_components')->where('addon_option_id', $addon['options'][0]['id'])->update(['quantity' => '99']);
    $this->postJson($this->posUrl.'/orders/'.$id.'/reverse', ['reason' => 'Snapshot', 'request_id' => str_repeat('e', 32)], $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 100000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
});

test('complete product creation is atomic and inventory references remain branch scoped', function () {
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $foreignSupply = DB::table('inventory_items')->insertGetId(['merchant_id' => $other, 'kind' => 'packaging', 'name' => 'Cabang lain', 'unit' => 'pcs', 'created_at' => now(), 'updated_at' => now()]);
    $supply = $this->postJson($ops.'/packaging', ['name' => 'Box', 'unit' => 'pcs'], $this->posHeaders)->assertCreated()->json('id');
    $base = ['name' => 'Produk lengkap', 'sku' => 'LENGKAP', 'selling_price' => '10000', 'type' => 'retail', 'is_active' => true, 'category_id' => DB::table('products')->where('id', $this->posProduct)->value('category_id')];
    $config = ['packaging' => [['inventory_item_id' => $supply, 'quantity' => '1', 'selling_price' => '12000']], 'variants' => [['name' => 'Jumbo', 'sku' => 'LENGKAP-JUMBO', 'selling_price' => '15000', 'is_active' => true, 'packaging' => [['inventory_item_id' => $supply, 'quantity' => '2', 'selling_price' => '18000']]]], 'group_ids' => []];
    $bad = $config;
    $bad['variants'][0]['sku'] = 'POS-KOPI';
    $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), ...$base, 'configuration' => $bad], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseMissing('products', ['sku' => 'LENGKAP']);
    $bad = $config;
    $bad['variants'][0]['packaging'][0]['inventory_item_id'] = $foreignSupply;
    $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), ...$base, 'configuration' => $bad], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseMissing('products', ['sku' => 'LENGKAP']);
    $id = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), ...$base, 'configuration' => $config], $this->posHeaders)->assertCreated()->assertJsonCount(1, 'configuration.variants')->json('id');
    $this->getJson($catalog.'/inventory-options?ids[]='.$foreignSupply, $this->posHeaders)->assertOk()->assertJsonMissing(['id' => $foreignSupply, 'name' => 'Cabang lain']);
    $saved = $this->getJson($catalog.'/products/'.$id, $this->posHeaders)->assertOk()->json('configuration');
    $this->putJson($catalog.'/products/'.$id.'/branch', ['selling_price' => '99999', 'is_available' => false], $this->posHeaders)->assertNoContent();
    $this->putJson($catalog.'/products/'.$id, [...$base, 'configuration' => $saved], $this->posHeaders)->assertOk()->assertJsonPath('effective_selling_price', '10000.00')->assertJsonPath('effective_available', true);
    $this->assertDatabaseMissing('merchant_products', ['merchant_id' => $this->posMerchant, 'product_id' => $id]);
    $bad = $saved;
    $bad['variants'] = [];
    $this->putJson($catalog.'/products/'.$id, [...$base, 'name' => 'Ne boleh berubah', 'configuration' => $bad], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseHas('products', ['id' => $id, 'name' => 'Produk lengkap']);
    $this->postJson($catalog.'/addon-groups', ['name' => 'Bukan cabang ini', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true, 'options' => [['name' => 'Asing', 'unit' => 'pcs', 'price_delta' => '0', 'is_active' => true, 'components' => [['inventory_item_id' => $foreignSupply, 'quantity' => '1']]]]], $this->posHeaders)->assertUnprocessable();
    $this->actingAs($this->posStaff)->putJson($catalog.'/products/'.$id, [...$base, 'configuration' => $saved], $this->posHeaders)->assertForbidden();
    $this->getJson($catalog.'/inventory-options', $this->posHeaders)->assertForbidden();
});

test('variant switch retains hidden fulfillment configuration and immutable recipe cost through deletion and refund', function () {
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $base = DB::table('products')->find($this->posProduct);
    $body = ['name' => $base->name, 'sku' => $base->sku, 'category_id' => $base->category_id, 'selling_price' => '12500.50', 'type' => 'recipe', 'is_active' => true, 'has_variants' => true, 'configuration' => ['packaging' => fulfillmentFixture(null, null), 'variants' => [['name' => 'Large', 'sku' => 'SWITCH-L', 'selling_price' => '30000.75', 'custom_configuration' => true, 'is_active' => true, 'packaging' => fulfillmentFixture(null, null)]]]];
    $variant = $this->putJson($catalog.'/products/'.$base->id, $body, $this->posHeaders)->assertOk()->json('configuration.variants.0.id');
    $this->putJson($catalog.'/products/'.$base->id, [...$body, 'has_variants' => false], $this->posHeaders)->assertOk()->assertJsonCount(1, 'configuration.variants');
    $this->putJson($catalog.'/products/'.$base->id, [...$body, 'configuration' => ['variants' => [[...$body['configuration']['variants'][0], 'id' => $variant]]]], $this->posHeaders)->assertOk();
    $sale = [...$this->posPayload, 'received_amount' => '100000', 'expected_total_minor' => 6000150, 'items' => [[...$this->posPayload['items'][0], 'variant_id' => $variant]]];
    $id = $this->postJson($this->posUrl.'/checkout', $sale, $this->posHeaders)->assertCreated()->json('id');
    $cost = DB::table('sales_order_lines')->where('order_id', $id)->value('unit_cost_minor');
    $this->deleteJson($catalog.'/products/'.$base->id, [], $this->posHeaders)->assertNoContent();
    $this->postJson($this->posUrl.'/orders/'.$id.'/reverse', ['reason' => 'Snapshot', 'request_id' => str_repeat('e', 32)], $this->posHeaders)->assertOk();
    expect(DB::table('sales_order_lines')->where('order_id', $id)->value('unit_cost_minor'))->toBe($cost);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
});

test('deleting addon groups and options preserves snapshots and enforces minimum selections', function () {
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $groupBody = ['name' => 'Grup hapus', 'min_selections' => 1, 'max_selections' => 2, 'is_active' => true, 'options' => [['name' => 'Madu', 'price_delta' => '1000', 'is_active' => true], ['name' => 'Gula', 'price_delta' => '0', 'is_active' => true]]];
    $group = $this->postJson($catalog.'/addon-groups', $groupBody, $this->posHeaders)->assertCreated()->json();
    $url = $catalog.'/addon-groups/'.$group['id'];
    $this->putJson($catalog.'/products/'.$this->posProduct.'/addon-groups', ['group_ids' => [$group['id']]], $this->posHeaders)->assertOk();
    $body = [...$this->posPayload, 'expected_total_minor' => 5200002, 'items' => [[...$this->posPayload['items'][0], 'addon_ids' => [$group['options'][0]['id']]]]];
    $order = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->json('id');
    $this->deleteJson($url.'/options/'.$group['options'][0]['id'], [], $this->posHeaders)->assertNoContent();
    $remaining = $this->getJson($catalog.'/addon-groups', $this->posHeaders)->assertOk()->assertJsonPath('groups.0.max_selections', 1)->assertJsonCount(1, 'groups.0.options')->json('groups.0');
    $this->deleteJson($url.'/options/'.$remaining['options'][0]['id'], [], $this->posHeaders)->assertConflict();
    $this->putJson($url, [...$remaining, 'min_selections' => 0], $this->posHeaders)->assertOk();
    $this->deleteJson($url.'/options/'.$remaining['options'][0]['id'], [], $this->posHeaders)->assertNoContent();
    $this->getJson($catalog.'/addon-groups', $this->posHeaders)->assertOk()->assertJsonPath('groups.0.max_selections', 0)->assertJsonCount(0, 'groups.0.options');
    $this->deleteJson($url, [], $this->posHeaders)->assertNoContent();
    $this->getJson($catalog.'/addon-groups', $this->posHeaders)->assertOk()->assertJsonCount(0, 'groups');
    $this->postJson($this->posUrl.'/quote', ['items' => $body['items']], $this->posHeaders)->assertUnprocessable();
    $this->getJson($this->posUrl.'/orders/'.$order, $this->posHeaders)->assertOk()->assertJsonPath('lines.0.addons.0.name', 'Madu');
    $this->postJson($this->posUrl.'/orders/'.$order.'/reverse', ['request_id' => str_repeat('e', 32), 'reason' => 'Refund add-on terhapus'], $this->posHeaders)->assertOk();
    $this->getJson($catalog.'/products/'.$this->posProduct.'/addon-groups', $this->posHeaders)->assertOk()->assertJsonCount(0, 'group_ids');
});

test('fulfillment packaging inclusion and variant inheritance use recipe costs and block missing packaging costs', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $cup = $this->postJson($ops.'/packaging', ['name' => 'Cup', 'unit' => 'pcs', 'selling_price' => '1000.25', 'cost_price' => '500.10'], $this->posHeaders)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $cup)->update(['stock_units' => 100000]);
    $p = DB::table('products')->find($this->posProduct);
    $body = ['name' => $p->name, 'sku' => $p->sku, 'category_id' => $p->category_id, 'selling_price' => '20000.50', 'type' => 'recipe', 'is_active' => true, 'has_variants' => true, 'configuration' => ['packaging' => fulfillmentFixture(null, $cup), 'variants' => [['name' => 'Inherited', 'sku' => 'INHERIT-L', 'is_active' => true, 'custom_configuration' => false, 'packaging' => []]]]];
    $v = $this->putJson($catalog.'/products/'.$p->id, $body, $this->posHeaders)->assertOk()->json('configuration.variants.0.id');
    $items = [[...$this->posPayload['items'][0], 'variant_id' => $v]];
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 4000100)->assertJsonPath('lines.0.unit_cost_minor', 50010);
    $sale = $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'items' => $items, 'expected_total_minor' => 4000100], $this->posHeaders)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $cup)->update(['cost_price' => null]);
    $this->postJson($this->posUrl.'/quote',['items' => $items],$this->posHeaders)->assertUnprocessable();
    $this->postJson($this->posUrl.'/orders/'.$sale.'/reverse',['reason' => 'Snapshot', 'request_id' => str_repeat('e',32)],$this->posHeaders)->assertOk();
    $this->assertDatabaseHas('sales_order_lines',['order_id' => $sale, 'unit_cost_minor' => 50010]);
});
