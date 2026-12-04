<?php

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
    $this->posProduct = $this->postJson($catalog.'/products', [
        'name' => 'Kopi uji', 'sku' => 'POS-KOPI', 'category_id' => $category,
        'selling_price' => '25000.01', 'cost_price' => '10000', 'type' => 'recipe', 'is_active' => true,
    ], $this->posHeaders)->assertCreated()->json('id');
    $operations = "/api/v1/operations/{$this->posMerchant}";
    $this->posIngredient = $this->postJson($operations.'/ingredients', [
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

test('packaging selected at POS consumes stock once and reusable assets never consume stock', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $package = $this->postJson($ops.'/packaging', ['name' => 'Cup', 'unit' => 'pcs', 'size' => 'M', 'is_asset' => false, 'product_ids' => [$this->posProduct]], $this->posHeaders)->assertCreated()->json('id');
    $asset = $this->postJson($ops.'/packaging', ['name' => 'Gelas kaca', 'unit' => 'pcs', 'is_asset' => true, 'product_ids' => [$this->posProduct]], $this->posHeaders)->assertCreated()->json('id');
    $this->postJson($ops.'/inventory/'.$asset.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '3', 'note' => 'Aset'], $this->posHeaders)->assertUnprocessable();
    $this->postJson($ops.'/inventory/'.$package.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '10', 'note' => 'Kemasan awal'], $this->posHeaders)->assertCreated();
    $this->getJson($this->posUrl.'/catalog', $this->posHeaders)->assertOk()->assertJsonCount(2, 'products.data.0.packaging');
    $this->postJson($this->posUrl.'/checkout', $this->posPayload, $this->posHeaders)->assertUnprocessable();
    $body = [...$this->posPayload, 'items' => [[...$this->posPayload['items'][0], 'packaging_id' => $package]]];
    $id = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->assertJsonPath('lines.0.packaging_name', 'Cup · M')->json('id');
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $package, 'stock_units' => 80000]);
    $this->postJson($this->posUrl.'/orders/'.$id.'/reverse', ['reason' => 'Uji refund', 'request_id' => str_repeat('f', 32)], $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $package, 'stock_units' => 100000]);
    $body['request_id'] = str_repeat('b', 32);
    $body['items'][0]['packaging_id'] = $asset;
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->assertJsonPath('lines.0.packaging_is_asset', true);
    $this->assertDatabaseHas('inventory_items', ['id' => $asset, 'stock_units' => 0]);
    expect(DB::table('inventory_movements')->where('inventory_item_id', $asset)->count())->toBe(0);
    $this->deleteJson($ops.'/packaging/'.$asset, [], $this->posHeaders)->assertConflict();
    $wrong = $this->postJson($ops.'/packaging', ['name' => 'Box tanpa penugasan', 'unit' => 'pcs'], $this->posHeaders)->assertCreated()->json('id');
    $body['request_id'] = str_repeat('c', 32);
    $body['items'][0]['packaging_id'] = $wrong;
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertUnprocessable();
});

test('recipes save multiple ingredients per portion atomically and reject packaging as an ingredient', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $egg = $this->postJson($ops.'/ingredients', ['name' => 'Telur', 'unit' => 'butir'], $this->posHeaders)->assertCreated()->json('id');
    $this->postJson($ops.'/ingredients', ['name' => 'Invalid', 'unit' => 'sebarang'], $this->posHeaders)->assertUnprocessable();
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

test('product and variant packaging prices include addons and refund the original combined stock exactly once', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $supplies = [];
    foreach (['Cup M', 'Cup L', 'Sedotan'] as $name) {
        $item = $this->postJson($ops.'/packaging', ['name' => $name, 'unit' => 'pcs'], $this->posHeaders)->assertCreated()->json('id');
        $supplies[$name] = $item;
        $this->postJson($ops.'/inventory/'.$item.'/movements', ['request_id' => str_repeat('d', 32), 'direction' => 'in', 'quantity' => '10', 'note' => 'Awal'], $this->posHeaders)->assertCreated();
    }
    $asset = $this->postJson($ops.'/packaging', ['name' => 'Gelas cafe', 'unit' => 'pcs', 'is_asset' => true], $this->posHeaders)->assertCreated()->json('id');
    $addon = $this->postJson($catalog.'/addon-groups', ['name' => 'Extra shot', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true,
        'options' => [['name' => 'Extra shot + sedotan', 'price_delta' => '1500.25', 'unit' => 'porsi', 'is_active' => true,
            'components' => [['inventory_item_id' => $this->posIngredient, 'quantity' => '2.5'], ['inventory_item_id' => $supplies['Sedotan'], 'quantity' => '1'], ['inventory_item_id' => $asset, 'quantity' => '1']]]]], $this->posHeaders)->assertCreated()->json();
    $base = ['name' => 'Kopi kemasan', 'sku' => 'POS-KOPI', 'category_id' => DB::table('products')->where('id', $this->posProduct)->value('category_id'), 'selling_price' => '25000.01', 'type' => 'recipe', 'is_active' => true];
    $pack = fn ($id, $price) => ['inventory_item_id' => $id, 'quantity' => '1', 'selling_price' => $price];
    $config = ['packaging' => [$pack($supplies['Cup M'], '20000.10')], 'group_ids' => [$addon['id']],
        'variants' => [['name' => 'Besar', 'sku' => 'POS-BESAR', 'selling_price' => '25000.10', 'is_active' => true,
            'packaging' => [$pack($supplies['Cup L'], '28000.15'), $pack($asset, '27000')]]]];
    $saved = $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'configuration' => $config], $this->posHeaders)->assertOk()->json('configuration');
    $variant = $saved['variants'][0]['id'];
    $this->getJson($catalog.'/products/'.$this->posProduct, $this->posHeaders)->assertOk()->assertJsonPath('configuration.variants.0.id', $variant);
    $this->getJson($this->posUrl.'/catalog', $this->posHeaders)->assertOk()->assertJsonPath('products.data.0.variants.0.packaging.0.price_minor', 2800015);
    $items = [[...$this->posPayload['items'][0], 'variant_id' => $variant, 'packaging_id' => $supplies['Cup L'], 'addon_ids' => [$addon['options'][0]['id']]]];
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 5900080);
    $body = [...$this->posPayload, 'items' => $items, 'expected_total_minor' => 5900080];
    $this->postJson($this->posUrl.'/checkout', [...$body, 'expected_total_minor' => 1], $this->posHeaders)->assertConflict();
    DB::table('inventory_items')->where('id', $supplies['Cup L'])->update(['stock_units' => 10000]);
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
    DB::table('inventory_items')->where('id', $supplies['Cup L'])->update(['stock_units' => 100000]);
    $sale = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->assertJsonPath('lines.0.unit_minor', 2950040)->assertJsonPath('lines.0.addons.0.unit', 'porsi')->json('id');
    $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertOk();
    foreach (['Cup L' => 80000, 'Sedotan' => 80000, 'Cup M' => 100000] as $name => $balance) {
        $this->assertDatabaseHas('inventory_items', ['id' => $supplies[$name], 'stock_units' => $balance]);
    }
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 589998]);
    $this->assertDatabaseHas('inventory_items', ['id' => $asset, 'stock_units' => 0]);
    DB::table('addon_components')->where('addon_option_id', $addon['options'][0]['id'])->update(['quantity' => '99']);
    $reverse = ['reason' => 'Refund takaran lama', 'request_id' => str_repeat('e', 32)];
    $this->postJson($this->posUrl.'/orders/'.$sale.'/reverse', $reverse, $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/orders/'.$sale.'/reverse', $reverse, $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $supplies['Sedotan'], 'stock_units' => 100000]);
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'packaging_id' => $supplies['Cup M']]]], $this->posHeaders)->assertUnprocessable();
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'variant_id' => null]]], $this->posHeaders)->assertUnprocessable();
    $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'has_variants' => false], $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'variant_id' => null, 'packaging_id' => $supplies['Cup M'], 'addon_ids' => []]]], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 4000020);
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
    $this->postJson($catalog.'/products', [...$base, 'configuration' => $bad], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseMissing('products', ['sku' => 'LENGKAP']);
    $bad = $config;
    $bad['variants'][0]['packaging'][0]['inventory_item_id'] = $foreignSupply;
    $this->postJson($catalog.'/products', [...$base, 'configuration' => $bad], $this->posHeaders)->assertUnprocessable();
    $this->assertDatabaseMissing('products', ['sku' => 'LENGKAP']);
    $id = $this->postJson($catalog.'/products', [...$base, 'configuration' => $config], $this->posHeaders)->assertCreated()->assertJsonCount(1, 'configuration.variants')->json('id');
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

test('variant switch retains hidden configuration and packaging cost snapshots survive product deletion and refund', function () {
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $package = $this->postJson($ops.'/packaging', ['name' => 'Cup biaya', 'unit' => 'pcs'], $this->posHeaders)->assertCreated()->json('id');
    $this->postJson($ops.'/inventory/'.$package.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '10', 'note' => 'Awal'], $this->posHeaders)->assertCreated();
    $base = ['name' => 'Kopi switch', 'sku' => 'POS-KOPI', 'category_id' => DB::table('products')->where('id', $this->posProduct)->value('category_id'), 'selling_price' => '12500.50', 'cost_price' => '5000.25', 'type' => 'recipe', 'is_active' => true];
    $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'has_variants' => true], $this->posHeaders)->assertUnprocessable();
    $pack = ['inventory_item_id' => $package, 'quantity' => '1', 'selling_price' => '30000.75', 'cost_price' => '7250.50'];
    $configuration = ['packaging' => [], 'group_ids' => [], 'variants' => [['name' => 'Besar biaya', 'sku' => 'BIAYA-L', 'is_active' => true, 'selling_price' => null, 'cost_price' => null, 'packaging' => [$pack]]]];
    $variant = $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'has_variants' => true, 'configuration' => $configuration], $this->posHeaders)->assertOk()->assertJsonPath('has_variants', true)->json('configuration.variants.0.id');
    $this->postJson($this->posUrl.'/quote', ['items' => $this->posPayload['items']], $this->posHeaders)->assertUnprocessable();
    $off = $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'has_variants' => false, 'configuration' => ['variants' => [], 'packaging' => [], 'group_ids' => []]], $this->posHeaders)->assertOk();
    $off->assertJsonCount(1, 'configuration.variants');
    $this->getJson($this->posUrl.'/catalog', $this->posHeaders)->assertOk()->assertJsonCount(0, 'products.data.0.variants');
    $this->postJson($this->posUrl.'/quote', ['items' => $this->posPayload['items']], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 2500100);
    $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'has_variants' => true], $this->posHeaders)->assertOk();
    $body = [...$this->posPayload, 'received_amount' => '100000', 'expected_total_minor' => 6000150, 'items' => [[...$this->posPayload['items'][0], 'variant_id' => $variant, 'packaging_id' => $package]]];
    $order = $this->postJson($this->posUrl.'/checkout', $body, $this->posHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $order, 'unit_cost_minor' => 725050]);
    $link = $this->postJson('/api/v1/menu-links/'.$this->posMerchant, ['label' => 'Biaya tersembunyi'], $this->posHeaders)->assertCreated()->json('url');
    $public = '/api/v1/menu/'.basename($link);
    $this->getJson($public)->assertOk()->assertJsonMissingPath('products.data.0.cost_price')->assertJsonMissingPath('products.data.0.variants.0.cost_price');
    $this->actingAs($this->posStaff)->deleteJson($catalog.'/products/'.$this->posProduct, [], $this->posHeaders)->assertForbidden();
    $this->actingAs($this->posOwner);
    $this->deleteJson($catalog.'/products/'.$this->posProduct, [], $this->posHeaders)->assertNoContent();
    $this->deleteJson($catalog.'/products/'.$this->posProduct, [], $this->posHeaders)->assertNoContent();
    $this->getJson($catalog.'/products', $this->posHeaders)->assertOk()->assertJsonCount(0, 'products')->assertJsonPath('quota.used', 0);
    $this->getJson($catalog.'/products/'.$this->posProduct, $this->posHeaders)->assertNotFound();
    $this->getJson($public)->assertOk()->assertJsonCount(0, 'products.data');
    $this->getJson($this->posUrl.'/orders/'.$order, $this->posHeaders)->assertOk()->assertJsonPath('lines.0.product_name', 'Kopi switch');
    $this->postJson($this->posUrl.'/checkout', [...$body, 'request_id' => str_repeat('b', 32)], $this->posHeaders)->assertUnprocessable();
    $this->postJson($this->posUrl.'/orders/'.$order.'/reverse', ['request_id' => str_repeat('f', 32), 'reason' => 'Refund produk terhapus'], $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $package, 'stock_units' => 100000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $this->posIngredient, 'stock_units' => 1000000]);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $order, 'unit_cost_minor' => 725050]);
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

test('master packaging inclusion and custom variant inheritance are calculated by the server and preserve refunds', function () {
    $ops = '/api/v1/operations/'.$this->posMerchant;
    $catalog = '/api/v1/catalog/'.$this->posMerchant;
    $cup = $this->postJson($ops.'/packaging', ['name' => 'Cup master', 'unit' => 'pcs', 'selling_price' => '1000.25', 'cost_price' => '500.10'], $this->posHeaders)->assertCreated()->json('id');
    $glass = $this->postJson($ops.'/packaging', ['name' => 'Gelas master', 'unit' => 'pcs', 'is_asset' => true, 'selling_price' => '2000', 'cost_price' => '1000'], $this->posHeaders)->assertCreated()->json('id');
    $glove = $this->postJson($ops.'/packaging', ['name' => 'Hand glove', 'unit' => 'pcs', 'selling_price' => '500', 'cost_price' => '250'], $this->posHeaders)->assertCreated()->json('id');
    foreach ([$cup, $glove] as $item) {
        $this->postJson($ops.'/inventory/'.$item.'/movements', ['request_id' => str_repeat('e', 32), 'direction' => 'in', 'quantity' => '10', 'note' => 'Awal'], $this->posHeaders)->assertCreated();
    }
    $base = ['name' => 'Master include', 'sku' => 'POS-KOPI', 'category_id' => DB::table('products')->where('id', $this->posProduct)->value('category_id'), 'selling_price' => '20000.50', 'cost_price' => '8000.25', 'type' => 'recipe', 'is_active' => true, 'has_variants' => true];
    $pack = fn ($id, $include) => ['inventory_item_id' => $id, 'quantity' => '1', 'use_master_price' => true, 'price_included' => $include];
    $config = ['packaging' => [$pack($cup, true)], 'group_ids' => [], 'variants' => [
        ['name' => 'Default', 'sku' => 'MASTER-S', 'is_active' => true, 'custom_configuration' => false, 'selling_price' => '99999', 'packaging' => []],
        ['name' => 'Khusus', 'sku' => 'MASTER-L', 'is_active' => true, 'custom_configuration' => true, 'selling_price' => '25000.50', 'cost_price' => '10000.25', 'packaging' => [$pack($glass, false)]],
    ]];
    $saved = $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'configuration' => $config], $this->posHeaders)->assertOk()->json('configuration');
    $default = $saved['variants'][0]['id'];
    $custom = $saved['variants'][1]['id'];
    $items = [[...$this->posPayload['items'][0], 'variant_id' => $default, 'packaging_id' => $cup]];
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 4000100);
    $sale = $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'items' => $items, 'expected_total_minor' => 4000100], $this->posHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale, 'unit_cost_minor' => 800025]);
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'variant_id' => $custom, 'packaging_id' => $glass]]], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 5400100);
    $this->putJson($ops.'/packaging/'.$cup, ['name' => 'Cup master', 'unit' => 'pcs', 'selling_price' => '1200.50', 'cost_price' => '600.25'], $this->posHeaders)->assertOk();
    $saved['packaging'][0]['price_included'] = false;
    $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'configuration' => $saved], $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 4240200);
    $saved['variants'][1]['custom_configuration'] = false;
    $inherited = $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'configuration' => $saved], $this->posHeaders)->assertOk()->json('configuration');
    expect((float) $inherited['variants'][1]['selling_price'])->toBe(25000.50);
    expect($inherited['variants'][1]['packaging'][0]['inventory_item_id'])->toBe($glass);
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'variant_id' => $custom]]], $this->posHeaders)->assertOk()->assertJsonPath('total_minor', 4240200);
    $this->postJson($this->posUrl.'/quote', ['items' => [[...$items[0], 'variant_id' => $custom, 'packaging_id' => $glass]]], $this->posHeaders)->assertUnprocessable();
    $addon = $this->postJson($catalog.'/addon-groups', ['name' => 'Alat makan tambahan', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true,
        'options' => [['name' => 'Tambah hand glove', 'price_delta' => '500', 'unit' => 'pcs', 'is_active' => true, 'components' => [['inventory_item_id' => $glove, 'quantity' => '1']]]]], $this->posHeaders)->assertCreated()->json();
    $this->putJson($catalog.'/products/'.$this->posProduct.'/addon-groups', ['group_ids' => [$addon['id']]], $this->posHeaders)->assertOk();
    $second = $this->postJson($this->posUrl.'/checkout', [...$this->posPayload, 'request_id' => str_repeat('b', 32), 'items' => [[...$items[0], 'addon_ids' => [$addon['options'][0]['id']]]], 'expected_total_minor' => 4340200], $this->posHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('inventory_items', ['id' => $glove, 'stock_units' => 80000]);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $second, 'unit_cost_minor' => 860050]);
    $this->postJson($this->posUrl.'/orders/'.$sale.'/reverse', ['request_id' => str_repeat('f', 32), 'reason' => 'Refund harga include awal'], $this->posHeaders)->assertOk();
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale, 'unit_cost_minor' => 800025]);
    $this->assertDatabaseHas('inventory_items', ['id' => $cup, 'stock_units' => 80000]);
    $this->assertDatabaseHas('inventory_items', ['id' => $glass, 'stock_units' => 0]);
    $this->putJson($ops.'/packaging/'.$cup, ['name' => 'Cup master', 'unit' => 'pcs', 'selling_price' => '1200.50', 'cost_price' => null], $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertOk()->assertJsonPath('lines.0.unit_cost_minor', null);
    $this->putJson($ops.'/packaging/'.$cup, ['name' => 'Cup master', 'unit' => 'pcs', 'selling_price' => '9999999999.99'], $this->posHeaders)->assertOk();
    $inherited['packaging'][0]['quantity'] = '9999999999.9999';
    $this->putJson($catalog.'/products/'.$this->posProduct, [...$base, 'configuration' => $inherited], $this->posHeaders)->assertOk();
    $this->postJson($this->posUrl.'/quote', ['items' => $items], $this->posHeaders)->assertUnprocessable();
});
