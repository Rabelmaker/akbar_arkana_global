<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

function loyaltyKey(): string
{
    static $key = 0;

    return substr(hash('sha256', 'loyalty-test:'.++$key), 0, 32);
}
function loyaltyCustomer($test, string $phone = '081234567890'): int
{
    return $test->postJson($test->loyalty.'/customers', ['name' => 'Pelanggan poin', 'phone' => $phone, 'request_id' => loyaltyKey()], $test->headers)->assertOk()->json('customer.id');
}
function loyaltySale($test, int $customer, array $extra = []): array
{
    return ['request_id' => loyaltyKey(), 'items' => [['product_id' => $test->product, 'quantity' => 1, 'addon_ids' => []]], 'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 10000, 'customer_id' => $customer, ...$extra];
}
function loyaltyReward($test, array $extra = []): int
{
    return $test->postJson('/api/v1/promotions/'.$test->branch.'/vouchers', ['issuance_mode' => 'points', 'name' => 'Hadiah pelanggan', 'type' => 'fixed', 'value' => '10', 'point_cost' => 5, 'valid_days' => 30, 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$test->product], ...$extra], $test->headers)->assertCreated()->json('id');
}
function loyaltyCredit($test, int $customer, int $delta = 50): void
{
    $test->postJson($test->loyalty.'/customers/'.$customer.'/adjustments', ['delta' => $delta, 'reason' => 'Koreksi sintetis', 'request_id' => loyaltyKey()], $test->headers)->assertOk();
}

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->headers = ['Origin' => 'http://localhost'];
    $this->actingAs($this->owner)->withSession(['merchant_id' => $this->branch]);
    $this->loyalty = '/api/v1/loyalty/'.$this->branch;
    $this->pos = '/api/v1/pos/'.$this->branch;
    $category = $this->postJson('/api/v1/catalog/'.$this->branch.'/categories', ['name' => 'Poin', 'parent_id' => null], $this->headers)->assertCreated()->json('id');
    $this->product = $this->postJson('/api/v1/catalog/'.$this->branch.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Kopi poin', 'sku' => 'POINT-01', 'category_id' => $category, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 100, 'is_active' => true], $this->headers)->assertCreated()->json('id');
    $this->rule = ['enabled' => true, 'mode' => 'fixed', 'points' => 10, 'step' => '30', 'minimum' => '0'];
    $this->putJson($this->loyalty.'/settings', $this->rule, $this->headers)->assertOk();
    $this->postJson('/api/v1/cash/'.$this->branch.'/shifts', ['request_id' => loyaltyKey(), 'name' => 'Poin', 'opening_amount' => '0'], $this->headers)->assertCreated();
});

test('phone registration is normalized isolated and idempotent without login credentials', function () {
    $body = ['name' => 'Pelanggan poin', 'phone' => '0812 3456-7890', 'request_id' => loyaltyKey()];
    $id = $this->postJson($this->loyalty.'/customers', $body, $this->headers)->assertOk()->assertJsonPath('balance', 0)->json('customer.id');
    $this->postJson($this->loyalty.'/customers', $body, $this->headers)->assertOk()->assertJsonPath('customer.id', $id);
    $this->postJson($this->loyalty.'/customers', [...$body, 'name' => 'Berubah'], $this->headers)->assertConflict();
    foreach (['6281234567890', '+62 (812) 3456-7890'] as $phone) {
        $this->getJson($this->loyalty.'/lookup?phone='.urlencode($phone), $this->headers)->assertOk()->assertJsonPath('customer.id', $id);
    }
    $this->getJson('/api/v1/loyalty/'.$this->other.'/lookup?phone=081234567890', $this->headers)->assertNotFound();
    $this->postJson($this->loyalty.'/customers', [...$body, 'phone' => '123', 'request_id' => loyaltyKey()], $this->headers)->assertUnprocessable();
    $this->assertDatabaseCount('loyalty_accounts', 1);
});

test('only paid registered purchases earn once and pending orders preserve the original rule', function () {
    $customer = loyaltyCustomer($this);
    $body = loyaltySale($this, $customer, ['paid' => false]);
    $id = $this->postJson($this->pos.'/checkout', $body, $this->headers)->assertCreated()->assertJsonPath('points_earned', 0)->json('id');
    $this->putJson($this->loyalty.'/settings', [...$this->rule, 'enabled' => false, 'points' => 99], $this->headers)->assertOk();
    $pay = ['request_id' => loyaltyKey(), 'method' => 'transfer'];
    $this->postJson($this->pos.'/orders/'.$id.'/pay', $pay, $this->headers)->assertOk()->assertJsonPath('points_earned', 10)->assertJsonPath('points_balance', 10);
    $this->postJson($this->pos.'/orders/'.$id.'/pay', $pay, $this->headers)->assertOk()->assertJsonPath('points_balance', 10);
    $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer), $this->headers)->assertCreated()->assertJsonPath('points_earned', 0);
    $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['customer_id' => null]), $this->headers)->assertCreated()->assertJsonPath('points_earned', 0);
    $this->assertDatabaseCount('loyalty_entries', 1);
});

test('amount points use discounted net total rounded down without carrying remainders', function () {
    $customer = loyaltyCustomer($this);
    $this->putJson($this->loyalty.'/settings', [...$this->rule, 'mode' => 'amount', 'points' => 2], $this->headers)->assertOk();
    $discount = $this->postJson('/api/v1/promotions/'.$this->branch.'/discounts', ['name' => 'Potong 10', 'type' => 'percentage', 'value' => '10', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$this->product]], $this->headers)->assertCreated()->json('id');
    DB::table('sales_promotions')->where('id', $discount)->update(['rules_version' => 1]);
    $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['discount_id' => $discount, 'expected_total_minor' => 9000]), $this->headers)->assertCreated()->assertJsonPath('points_earned', 6);
    $this->putJson($this->loyalty.'/settings', [...$this->rule, 'minimum' => '101'], $this->headers)->assertOk();
    $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer), $this->headers)->assertCreated()->assertJsonPath('points_earned', 0);
});

test('personal vouchers reserve consume restore and stay immutable when the template changes', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this);
    $redeem = ['promotion_id' => $reward, 'request_id' => loyaltyKey()];
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', $redeem, $this->headers)->assertOk()->json('id');
    $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', $redeem, $this->headers)->assertOk()->assertJsonPath('id', $voucher);
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk()->assertJsonPath('balance', 45);
    DB::table('sales_promotions')->where('id', $reward)->update(['value_units' => 9999, 'is_active' => false, 'deleted_at' => now()]);
    $sale = loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'expected_total_minor' => 9000, 'paid' => false]);
    $id = $this->postJson($this->pos.'/checkout', $sale, $this->headers)->assertCreated()->assertJsonPath('discount_minor', 1000)->json('id');
    $this->postJson($this->pos.'/quote', $sale, $this->headers)->assertConflict();
    $this->postJson($this->pos.'/orders/'.$id.'/pay', ['request_id' => loyaltyKey(), 'method' => 'transfer'], $this->headers)->assertOk();
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $voucher, 'status' => 'used']);
    $reverse = ['request_id' => loyaltyKey(), 'reason' => 'Refund sintetis'];
    $this->postJson($this->pos.'/orders/'.$id.'/reverse', $reverse, $this->headers)->assertOk();
    $this->postJson($this->pos.'/orders/'.$id.'/reverse', $reverse, $this->headers)->assertOk();
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $voucher, 'status' => 'available', 'order_id' => null]);
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk()->assertJsonPath('balance', 45);
});

test('refund after earned points were spent creates debt and blocks further voucher use', function () {
    $customer = loyaltyCustomer($this);
    $id = $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer), $this->headers)->assertCreated()->json('id');
    $reward = loyaltyReward($this, ['point_cost' => 10]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $this->postJson($this->pos.'/orders/'.$id.'/reverse', ['request_id' => loyaltyKey(), 'reason' => 'Refund setelah tukar'], $this->headers)->assertOk()->assertJsonPath('points_balance', -10);
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher]), $this->headers)->assertUnprocessable();
    $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertUnprocessable();
});

test('free product reward discounts exactly one unit while addon and excluded packaging remain chargeable', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $ops = '/api/v1/operations/'.$this->branch;
    $pack = $this->postJson($ops.'/packaging', ['name' => 'Cup', 'unit' => 'pcs', 'selling_price' => '5'], $this->headers)->assertCreated()->json('id');
    $this->postJson($ops.'/inventory/'.$pack.'/movements', ['quantity' => '20', 'direction' => 'in', 'note' => 'Stok uji', 'request_id' => loyaltyKey()], $this->headers)->assertCreated();
    $group = $this->postJson('/api/v1/catalog/'.$this->branch.'/addon-groups', ['name' => 'Ekstra', 'min_selections' => 0, 'max_selections' => 1, 'is_active' => true, 'options' => [['name' => 'Shot', 'unit' => 'pcs', 'price_delta' => '7', 'is_active' => true, 'components' => []]]], $this->headers)->assertCreated()->json();
    $product = DB::table('products')->where('id', $this->product)->first();
    $this->putJson('/api/v1/catalog/'.$this->branch.'/products/'.$this->product, ['name' => $product->name, 'sku' => $product->sku, 'category_id' => $product->category_id, 'type' => 'retail', 'selling_price' => '100', 'is_active' => true, 'configuration' => ['group_ids' => [$group['id']], 'packaging' => fulfillmentFixture(null, $pack, false)]], $this->headers)->assertOk();
    $reward = loyaltyReward($this, ['type' => 'free_product', 'value' => '0', 'reward_product_id' => $this->product]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $other = $this->postJson('/api/v1/catalog/'.$this->branch.'/products', ['name' => 'Other menu', 'sku' => 'OTHER-REWARD', 'category_id' => $product->category_id, 'type' => 'retail', 'selling_price' => '100', 'opening_stock' => 10, 'is_active' => true, 'configuration' => noPackagingFixture()], $this->headers)->assertCreated()->json('id');
    $body = loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'expected_total_minor' => 22400, 'items' => [['product_id' => $this->product, 'quantity' => 2, 'addon_ids' => [$group['options'][0]['id']], 'packaging_id' => $pack], ['product_id' => $other, 'quantity' => 1, 'addon_ids' => []]]]);
    $this->postJson($this->pos.'/quote', $body, $this->headers)->assertOk()->assertJsonPath('discount_minor', 10000)->assertJsonPath('total_minor', 22400);
    $this->postJson($this->pos.'/checkout', $body, $this->headers)->assertCreated()->assertJsonPath('total_minor', 22400);
    $this->assertDatabaseHas('sales_order_lines', ['product_id' => $this->product, 'discount_minor' => 10000]);
    $this->assertDatabaseHas('sales_order_lines', ['product_id' => $other, 'discount_minor' => 0]);
});

test('zero total reward checkout consumes stock without earning or fictitious cashflow', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this, ['type' => 'free_product', 'value' => '0', 'reward_product_id' => $this->product]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $sale = loyaltySale($this, $customer, ['method' => 'cash', 'expected_total_minor' => 0, 'reward_voucher_id' => $voucher]);
    $id = $this->postJson($this->pos.'/checkout', $sale, $this->headers)->assertCreated()->assertJsonPath('payment_status', 'paid')->assertJsonPath('points_earned', 0)->json('id');
    $this->postJson($this->pos.'/checkout', $sale, $this->headers)->assertOk();
    expect(DB::table('cashflow_entries')->where('order_id', $id)->count())->toBe(0);
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $voucher, 'status' => 'used']);
    $stock = DB::table('product_stock_items')->where('product_id', $this->product)->where('merchant_id', $this->branch)->value('inventory_item_id');
    $this->assertDatabaseHas('inventory_items', ['id' => $stock, 'stock_units' => 990000]);
});

test('expired vouchers cannot be used revoked or renewed by refund', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this, ['valid_days' => 1]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $second = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json();
    $order = $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['reward_voucher_id' => $second['id'], 'expected_total_minor' => 9000]), $this->headers)->assertCreated()->json('id');
    $this->travel(2)->days();
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher]), $this->headers)->assertUnprocessable();
    $this->postJson($this->loyalty.'/vouchers/'.$voucher.'/revoke', ['request_id' => loyaltyKey(), 'reason' => 'Terlambat'], $this->headers)->assertConflict();
    $this->postJson($this->pos.'/orders/'.$order.'/reverse', ['request_id' => loyaltyKey(), 'reason' => 'Refund setelah tenggat'], $this->headers)->assertOk();
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $second['id'], 'expires_at' => $second['expires_at']]);
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk()->assertJsonPath('vouchers.0.status', 'expired');
});

test('owner revokes unused gifts once while cashiers can register but cannot adjust or configure', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $otherCustomer = loyaltyCustomer($this, '081299999999');
    $this->postJson($this->pos.'/quote', loyaltySale($this, $otherCustomer, ['reward_voucher_id' => $voucher]), $this->headers)->assertUnprocessable();
    $this->actingAs($this->staff);
    $this->getJson($this->loyalty.'/settings', $this->headers)->assertForbidden();
    $this->postJson($this->loyalty.'/customers/'.$customer.'/adjustments', ['delta' => 1, 'reason' => 'Uji', 'request_id' => loyaltyKey()], $this->headers)->assertForbidden();
    $this->postJson($this->loyalty.'/vouchers/'.$voucher.'/revoke', ['reason' => 'Uji', 'request_id' => loyaltyKey()], $this->headers)->assertForbidden();
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk();
    $this->actingAs($this->owner);
    $body = ['reason' => 'Salah penukaran', 'request_id' => loyaltyKey()];
    $this->postJson($this->loyalty.'/vouchers/'.$voucher.'/revoke', $body, $this->headers)->assertOk();
    $this->postJson($this->loyalty.'/vouchers/'.$voucher.'/revoke', $body, $this->headers)->assertOk();
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk()->assertJsonPath('balance', 50);
});

test('customer phone changes deletion and restoration preserve the point account', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer, 17);
    $url = '/api/v1/operations/'.$this->branch.'/customers/'.$customer;
    $this->putJson($url, ['name' => 'Pelanggan poin', 'phone' => '081277777777'], $this->headers)->assertUnprocessable();
    $this->putJson($url, ['name' => 'Pelanggan poin', 'phone' => '081277777777', 'phone_change_reason' => 'Nomor baru'], $this->headers)->assertOk();
    $this->getJson($this->loyalty.'/lookup?phone=081277777777', $this->headers)->assertOk()->assertJsonPath('balance', 17);
    $this->deleteJson($url, [], $this->headers)->assertNoContent();
    $this->postJson($this->loyalty.'/customers', ['name' => 'Daftar lagi', 'phone' => '081277777777', 'request_id' => loyaltyKey()], $this->headers)->assertConflict();
    $this->postJson($this->loyalty.'/customers/'.$customer.'/restore', ['reason' => 'Kembali aktif', 'request_id' => loyaltyKey()], $this->headers)->assertOk()->assertJsonPath('balance', 17);
    $this->postJson($this->loyalty.'/customers/'.$customer.'/restore', ['reason' => 'Tidak boleh memulihkan pelanggan aktif', 'request_id' => loyaltyKey()], $this->headers)->assertConflict();
});

test('pending customer assignment is allowed only before payment and old transactions never backfill', function () {
    $customer = loyaltyCustomer($this);
    $id = $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['customer_id' => null, 'paid' => false]), $this->headers)->assertCreated()->json('id');
    $this->postJson($this->loyalty.'/orders/'.$id.'/customer', ['customer_id' => $customer, 'request_id' => loyaltyKey()], $this->headers)->assertOk();
    $this->postJson($this->pos.'/orders/'.$id.'/pay', ['method' => 'transfer', 'request_id' => loyaltyKey()], $this->headers)->assertOk()->assertJsonPath('points_earned', 10);
    $this->postJson($this->loyalty.'/orders/'.$id.'/customer', ['customer_id' => $customer, 'request_id' => loyaltyKey()], $this->headers)->assertConflict();
    $pending = $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['paid' => false]), $this->headers)->assertCreated()->json('id');
    DB::table('sales_orders')->where('id', $pending)->update(['loyalty_rule' => null]);
    $this->postJson($this->pos.'/orders/'.$pending.'/pay', ['method' => 'transfer', 'request_id' => loyaltyKey()], $this->headers)->assertOk()->assertJsonPath('points_earned', 0);
});

test('free variant targets enforce the SKU and stock failure does not consume the gift', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $category = DB::table('products')->where('id', $this->product)->value('category_id');
    $product = $this->postJson('/api/v1/catalog/'.$this->branch.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Teh varian', 'sku' => 'LOY-VAR', 'category_id' => $category, 'type' => 'retail', 'has_variants' => true, 'selling_price' => '50', 'is_active' => true, 'configuration' => ['packaging' => fulfillmentFixture(null, null), 'variants' => [['name' => 'Small', 'sku' => 'LOY-S', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 3], ['name' => 'Large', 'sku' => 'LOY-L', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 3]]]], $this->headers)->assertCreated()->json();
    $template = ['issuance_mode' => 'points', 'name' => 'Hadiah varian', 'type' => 'free_product', 'value' => '0', 'point_cost' => 5, 'min_purchase' => '0', 'is_active' => true, 'reward_product_id' => $product['id']];
    $this->postJson('/api/v1/promotions/'.$this->branch.'/vouchers', $template, $this->headers)->assertUnprocessable()->assertJsonValidationErrors('reward_variant_id');
    $reward = loyaltyReward($this, ['type' => 'free_product', 'value' => '0', 'reward_product_id' => $product['id'], 'reward_variant_id' => $product['configuration']['variants'][0]['id']]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $items = [['product_id' => $product['id'], 'variant_id' => $product['configuration']['variants'][1]['id'], 'quantity' => 2, 'addon_ids' => []]];
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'items' => $items]), $this->headers)->assertUnprocessable();
    $items[0]['variant_id'] = $product['configuration']['variants'][0]['id'];
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'items' => $items]), $this->headers)->assertOk()->assertJsonPath('total_minor', 5000);
    $stock = DB::table('product_stock_items')->where('merchant_id', $this->branch)->where('product_id', $product['id'])->where('variant_key', $items[0]['variant_id'])->value('inventory_item_id');
    DB::table('inventory_items')->where('id', $stock)->update(['stock_units' => 0]);
    $this->postJson($this->pos.'/checkout', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'items' => $items, 'expected_total_minor' => 5000]), $this->headers)->assertUnprocessable();
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $voucher, 'status' => 'available', 'order_id' => null]);
    $this->assertDatabaseCount('sales_orders', 0);
});

test('canceling an unpaid reservation releases the gift and disabled programs honor existing issued vouchers', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this, ['valid_days' => null]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->assertJsonPath('expires_at', null)->json('id');
    $body = loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'expected_total_minor' => 9000, 'paid' => false]);
    $id = $this->postJson($this->pos.'/checkout', $body, $this->headers)->assertCreated()->json('id');
    $this->postJson($this->pos.'/orders/'.$id.'/reverse', ['request_id' => loyaltyKey(), 'reason' => 'Batalkan belum lunas'], $this->headers)->assertOk();
    $this->assertDatabaseHas('loyalty_vouchers', ['id' => $voucher, 'status' => 'available', 'order_id' => null]);
    $this->getJson($this->loyalty.'/customers/'.$customer, $this->headers)->assertOk()->assertJsonPath('balance', 45);
    $this->putJson($this->loyalty.'/settings', [...$this->rule, 'enabled' => false], $this->headers)->assertOk();
    $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertUnprocessable();
    $this->postJson($this->pos.'/checkout', [...$body, 'request_id' => loyaltyKey(), 'paid' => true], $this->headers)->assertCreated()->assertJsonPath('points_earned', 0);
});

test('legacy phone conflicts are not merged and private rewards cannot stack with public discounts', function () {
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $reward = loyaltyReward($this, ['type' => 'percentage', 'value' => '25', 'max_discount' => '15']);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher]), $this->headers)->assertOk()->assertJsonPath('discount_minor', 1500);
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'discount_id' => 1]), $this->headers)->assertUnprocessable();
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher, 'voucher_code' => 'PUBLIC']), $this->headers)->assertUnprocessable();
    foreach (['Duplikat A', 'Duplikat B'] as $name) {
        DB::table('customers')->insert(['merchant_id' => $this->branch, 'name' => $name, 'phone' => '081211111111', 'phone_normalized' => '+6281211111111', 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->getJson($this->loyalty.'/lookup?phone=081211111111', $this->headers)->assertConflict();
    $this->assertDatabaseCount('loyalty_accounts', 1);
    $this->getJson($this->loyalty.'/customers/'.$customer.'/entries?per_page=25', $this->headers)->assertOk()->assertJsonPath('per_page', 25);
    $this->postJson($this->loyalty.'/customers/'.$customer.'/adjustments', ['request_id' => loyaltyKey(), 'delta' => 1, 'reason' => ''], $this->headers)->assertUnprocessable();
});

test('legacy customers without a valid phone can be restored without fabricating a loyalty identity', function () {
    $customer = DB::table('customers')->insertGetId(['merchant_id' => $this->branch, 'name' => 'Pelanggan lama', 'phone' => '123', 'deleted_at' => now(), 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson($this->loyalty.'/customers/'.$customer.'/restore', ['reason' => 'Pulihkan data lama', 'request_id' => loyaltyKey()], $this->headers)->assertOk()->assertJsonPath('registered', false)->assertJsonPath('balance', 0);
    $this->assertDatabaseHas('customers', ['id' => $customer, 'deleted_at' => null]);
    $this->assertDatabaseCount('loyalty_accounts', 0);
});

test('amount point settings reject a zero or fractional rupiah step before changing the rule', function () {
    foreach (['0', '0.50'] as $step) {
        $this->putJson($this->loyalty.'/settings', [...$this->rule, 'mode' => 'amount', 'step' => $step], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('step');
    }
    $this->getJson($this->loyalty.'/settings', $this->headers)->assertOk()->assertJsonPath('step_minor', 3000)->assertJsonPath('mode', 'fixed');
});

test('issued automatic gift vouchers retain their own rules after reward edits', function () {
    DB::table('products')->where('id', $this->product)->update(['cost_price' => '20']);
    $customer = loyaltyCustomer($this);
    loyaltyCredit($this, $customer);
    $rules = ['scope' => 'selected', 'mode' => 'fixed', 'quantity' => 2, 'cap' => 2, 'candidates' => [['product_id' => $this->product, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 2]]];
    $reward = loyaltyReward($this, ['type' => 'free_product', 'value' => '0', 'gift_rules' => $rules, 'product_scope' => 'all', 'product_ids' => []]);
    $voucher = $this->postJson($this->loyalty.'/customers/'.$customer.'/redemptions', ['promotion_id' => $reward, 'request_id' => loyaltyKey()], $this->headers)->assertOk()->json('id');
    $revised = [...$rules, 'quantity' => 1, 'cap' => 1];
    DB::table('sales_promotions')->where('id', $reward)->update(['gift_rules' => json_encode($revised)]);
    $this->postJson($this->pos.'/quote', loyaltySale($this, $customer, ['reward_voucher_id' => $voucher]), $this->headers)->assertOk()->assertJsonPath('lines.1.is_gift', true)->assertJsonPath('lines.1.quantity', 2)->assertJsonPath('total_minor', 10000);
    $other = loyaltyCustomer($this, '081298765432');
    $this->postJson($this->pos.'/quote', loyaltySale($this, $other, ['reward_voucher_id' => $voucher]), $this->headers)->assertUnprocessable();
});
