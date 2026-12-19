<?php

use App\Domains\Operations\FulfillmentPackaging;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->promoOwner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->promoStaff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->promoMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->promoHeaders = ['Origin' => 'http://localhost'];
    $this->actingAs($this->promoOwner)->withSession(['merchant_id' => $this->promoMerchant]);
    $this->promoUrl = '/api/v1/promotions/'.$this->promoMerchant;
    $this->promoPayload = ['name' => 'Promo uji', 'type' => 'percentage', 'value' => '10', 'min_purchase' => '0',
        'max_discount' => null, 'max_uses' => null, 'start_date' => null, 'end_date' => null, 'is_active' => true];
    $catalog = '/api/v1/catalog/'.$this->promoMerchant;
    $category = $this->postJson($catalog.'/categories', ['name' => 'Promo', 'parent_id' => null, 'sort_order' => 0, 'archived' => false], $this->promoHeaders)->assertCreated()->json('id');
    $product = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Produk promo', 'sku' => 'PROMO-01', 'category_id' => $category,
        'cost_price' => '20', 'selling_price' => '100.05', 'type' => 'retail', 'opening_stock' => 1000, 'is_active' => true], $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson('/api/v1/cash/'.$this->promoMerchant.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Uji', 'opening_amount' => '0'], $this->promoHeaders)->assertCreated();
    $this->promoPayload = [...$this->promoPayload, 'product_scope' => 'selected', 'product_ids' => [$product]];
    $this->promoPos = '/api/v1/pos/'.$this->promoMerchant;
    $this->promoSale = ['request_id' => str_repeat('b', 32), 'items' => [['product_id' => $product, 'quantity' => 1, 'variant_id' => null, 'addon_ids' => []]],
        'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 9005];
});

function automaticGiftRules(int $product, array $extra = []): array
{
    return ['scope' => 'selected', 'mode' => 'fixed', 'quantity' => 2, 'cap' => 5, 'candidates' => [['product_id' => $product, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 5]], ...$extra];
}
function automaticGiftVoucher($test, array $rules, array $extra = []): int
{
    return $test->postJson($test->promoUrl.'/vouchers', [...$test->promoPayload, 'code' => 'GIFT-AUTO', 'type' => 'free_product', 'value' => '0', 'product_scope' => 'all', 'product_ids' => [], 'gift_rules' => $rules, ...$extra], $test->promoHeaders)->assertCreated()->json('id');
}

test('public voucher automatically adds multiple free products with stock cost and idempotency', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    automaticGiftVoucher($this, automaticGiftRules($product));
    $body = [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO'];
    $quote = $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonCount(2, 'lines')->assertJsonPath('lines.1.is_gift', true)->assertJsonPath('lines.1.quantity', 2)->assertJsonPath('total_minor', 10005)->assertJsonPath('discount_minor', 20010)->json();
    $this->postJson($this->promoPos.'/checkout', [...$body, 'expected_total_minor' => 10005], $this->promoHeaders)->assertConflict();
    $checkout = [...$body, 'expected_total_minor' => 10005, 'expected_gift_signature' => $quote['gift_signature']];
    $id = $this->postJson($this->promoPos.'/checkout', $checkout, $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson($this->promoPos.'/checkout', $checkout, $this->promoHeaders)->assertOk()->assertJsonPath('id', $id);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $id, 'is_gift' => true, 'quantity' => 2, 'discount_minor' => 20010, 'unit_cost_minor' => 2000]);
    $this->assertDatabaseHas('inventory_items', ['id' => DB::table('product_stock_items')->where('product_id', $product)->value('inventory_item_id'), 'stock_units' => 9970000]);
    $this->assertDatabaseCount('sales_orders', 1);
});

test('gift multiples exclude gift value enforce cap and reject combined stock shortages', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    automaticGiftVoucher($this, automaticGiftRules($product, ['mode' => 'multiples', 'quantity' => 2, 'cap' => 3]), ['min_purchase' => '100']);
    $body = [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO', 'items' => [[...$this->promoSale['items'][0], 'quantity' => 2]]];
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('lines.1.quantity', 3)->assertJsonPath('total_minor', 20010);
    $stock = DB::table('product_stock_items')->where('product_id', $product)->value('inventory_item_id');
    DB::table('inventory_items')->where('id', $stock)->update(['stock_units' => 40000]);
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertUnprocessable()->assertSee('Voucher tidak diterapkan');
    $this->assertDatabaseCount('sales_orders', 0);
});

test('gift priorities fall through unavailable products and obey price and category constraints', function () {
    $paid = $this->promoSale['items'][0]['product_id'];
    $category = DB::table('products')->where('id', $paid)->value('category_id');
    $gift = $this->postJson('/api/v1/catalog/'.$this->promoMerchant.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Hadiah kedua', 'sku' => 'GIFT-02', 'category_id' => $category, 'selling_price' => '50', 'cost_price' => '5', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $this->promoHeaders)->assertCreated()->json('id');
    automaticGiftVoucher($this, automaticGiftRules($paid, ['scope' => 'categories', 'category_ids' => [(string) $category], 'maximum_price' => '60', 'quantity' => 2, 'candidates' => [['product_id' => $paid, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 2], ['product_id' => $gift, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 2]]]));
    $this->postJson($this->promoPos.'/quote', [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO'], $this->promoHeaders)->assertOk()->assertJsonPath('lines.1.product_id', $gift)->assertJsonPath('lines.1.quantity', 2)->assertJsonPath('total_minor', 10005);
});

test('gift validation rejects missing bounds invalid variants and merchant spoofing', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    $rules = automaticGiftRules($product);
    unset($rules['cap']);
    $body = [...$this->promoPayload, 'code' => 'GIFT-AUTO', 'type' => 'free_product', 'value' => '0', 'gift_rules' => $rules];
    $this->postJson($this->promoUrl.'/vouchers', $body, $this->promoHeaders)->assertUnprocessable();
    $rules = automaticGiftRules($product);
    $rules['candidates'][0]['variant_id'] = 99999;
    $this->postJson($this->promoUrl.'/vouchers', [...$body, 'gift_rules' => $rules], $this->promoHeaders)->assertUnprocessable();
    $this->postJson($this->promoPos.'/quote', [...$this->promoSale, 'items' => [[...$this->promoSale['items'][0], 'is_gift' => true]]], $this->promoHeaders)->assertUnprocessable();
});

test('automatic gifts cover required options packaging cost and original-cost stock refund', function () {
    $paid = $this->promoSale['items'][0]['product_id'];
    $category = DB::table('products')->where('id', $paid)->value('category_id');
    $gift = $this->postJson('/api/v1/catalog/'.$this->promoMerchant.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Hadiah lengkap', 'sku' => 'GIFT-BUNDLE', 'category_id' => $category, 'selling_price' => '50', 'cost_price' => '10', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $this->promoHeaders)->assertCreated()->json('id');
    $group = $this->postJson('/api/v1/catalog/'.$this->promoMerchant.'/addon-groups', ['name' => 'Pilihan wajib', 'min_selections' => 1, 'max_selections' => 1, 'is_active' => true, 'options' => [['name' => 'Rasa QA', 'price_delta' => '5', 'is_active' => true]]], $this->promoHeaders)->assertCreated()->json();
    $this->putJson('/api/v1/catalog/'.$this->promoMerchant.'/products/'.$gift.'/addon-groups', ['group_ids' => [$group['id']]], $this->promoHeaders)->assertOk();
    $box = DB::table('inventory_items')->insertGetId(['merchant_id' => $this->promoMerchant, 'kind' => 'packaging', 'name' => 'Kotak QA', 'unit' => 'pcs', 'cost_price' => '2', 'selling_price' => '3', 'stock_units' => 100000, 'stock_value' => '20', 'created_at' => now(), 'updated_at' => now()]);
    app(FulfillmentPackaging::class)->save($this->promoMerchant, $gift, 0, [['fulfillment' => 'dine_in', 'inventory_item_id' => null, 'quantity' => 1], ['fulfillment' => 'takeaway', 'inventory_item_id' => $box, 'quantity' => 1, 'price_included' => false]]);
    $rules = automaticGiftRules($gift, ['quantity' => 2]);
    $this->postJson($this->promoUrl.'/vouchers', [...$this->promoPayload, 'code' => 'BAD-GIFT', 'type' => 'free_product', 'value' => '0', 'gift_rules' => $rules], $this->promoHeaders)->assertUnprocessable();
    $rules['candidates'][0]['addon_ids'] = [$group['options'][0]['id']];
    automaticGiftVoucher($this, $rules);
    $body = [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO', 'fulfillment' => 'takeaway'];
    $quote = $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('total_minor', 10005)->assertJsonPath('discount_minor', 11600)->assertJsonPath('lines.1.unit_cost_minor', 1200)->json();
    $id = $this->postJson($this->promoPos.'/checkout', [...$body, 'expected_total_minor' => 10005, 'expected_gift_signature' => $quote['gift_signature']], $this->promoHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('inventory_items', ['id' => $box, 'stock_units' => 80000, 'stock_value' => '16']);
    DB::table('inventory_items')->where('id', $box)->update(['cost_price' => '9']);
    $this->postJson($this->promoPos.'/orders/'.$id.'/reverse', ['request_id' => bin2hex(random_bytes(16)), 'reason' => 'Refund fixture hadiah'], $this->promoHeaders)->assertOk();
    $this->assertDatabaseHas('inventory_items', ['id' => $box, 'stock_units' => 100000, 'stock_value' => '20']);
});

test('all-product rewards obey category price filters and deterministic priority', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    automaticGiftVoucher($this, automaticGiftRules($product, ['scope' => 'all', 'candidates' => [], 'quantity' => 1, 'cap' => 1, 'minimum_price' => '100', 'maximum_price' => '101']));
    $body = [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO'];
    $quote = $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('lines.1.product_id', $product)->json();
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('gift_signature', $quote['gift_signature']);
    $stock = DB::table('product_stock_items')->where('product_id', $product)->value('inventory_item_id');
    DB::table('inventory_items')->where('id', $stock)->update(['stock_units' => 20000]);
    $id = DB::table('sales_orders')->insertGetId(['merchant_id' => $this->promoMerchant, 'cashier_name' => 'QA', 'method' => 'transfer', 'request_id' => bin2hex(random_bytes(16)), 'request_hash' => str_repeat('a', 64), 'total_minor' => 100, 'stock_snapshot' => '{}', 'stock_pending' => true, 'reservation_deadline' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('stock_reservations')->insert(['order_id' => $id, 'inventory_item_id' => $stock, 'units' => 10000]);
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertUnprocessable()->assertSee('Voucher tidak diterapkan');
});

test('inventory costs and voucher counters do not invalidate an unchanged gift review', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    $promotion = automaticGiftVoucher($this, automaticGiftRules($product));
    $body = [...$this->promoSale, 'voucher_code' => 'GIFT-AUTO'];
    $quote = $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->json();
    DB::table('sales_promotions')->where('id', $promotion)->increment('used_count');
    DB::table('products')->where('id', $product)->update(['cost_price' => '21']);
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('gift_signature', $quote['gift_signature']);
    $id = $this->postJson($this->promoPos.'/checkout', [...$body, 'expected_total_minor' => 10005, 'expected_gift_signature' => $quote['gift_signature']], $this->promoHeaders)->assertCreated()->json('id');
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $id, 'is_gift' => true, 'unit_cost_minor' => 2100]);
});
