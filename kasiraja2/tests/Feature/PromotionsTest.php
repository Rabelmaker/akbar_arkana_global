<?php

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
        'selling_price' => '100.05', 'type' => 'retail', 'opening_stock' => 1000, 'is_active' => true], $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson('/api/v1/cash/'.$this->promoMerchant.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Uji', 'opening_amount' => '0'], $this->promoHeaders)->assertCreated();
    $this->promoPayload = [...$this->promoPayload, 'product_scope' => 'selected', 'product_ids' => [$product]];
    $this->promoPos = '/api/v1/pos/'.$this->promoMerchant;
    $this->promoSale = ['request_id' => str_repeat('b', 32), 'items' => [['product_id' => $product, 'quantity' => 1, 'variant_id' => null, 'addon_ids' => []]],
        'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 9005];
});

test('percentage discount rounds down cents and snapshots survive editing and archiving', function () {
    $id = $this->postJson($this->promoUrl.'/discounts', $this->promoPayload, $this->promoHeaders)->assertCreated()->json('id');
    $body = [...$this->promoSale, 'discount_id' => $id];
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('discount_minor', 1000)->assertJsonPath('total_minor', 9005);
    $order = $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertCreated()
        ->assertJsonPath('subtotal_minor', 10005)->assertJsonPath('discount_minor', 1000)->json('id');
    $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertOk()->assertJsonPath('id', $order);
    $this->assertDatabaseHas('sales_promotions', ['id' => $id, 'used_count' => 1]);
    $this->assertDatabaseHas('cashflow_entries', ['order_id' => $order, 'amount_minor' => 9005]);
    $this->putJson($this->promoUrl.'/discounts/'.$id, [...$this->promoPayload, 'name' => 'Revisi', 'value' => '20'], $this->promoHeaders)->assertOk();
    $this->patchJson($this->promoUrl.'/discounts/'.$id.'/archive', ['archived' => true], $this->promoHeaders)->assertOk();
    $this->getJson($this->promoPos.'/orders/'.$order, $this->promoHeaders)->assertOk()->assertJsonPath('promotion.name', 'Promo uji')->assertJsonPath('discount_minor', 1000);
    $this->postJson($this->promoPos.'/checkout', [...$body, 'request_id' => str_repeat('c', 32)], $this->promoHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 1);
});

test('voucher quotas are consumed once at checkout and not restored by refunds', function () {
    $id = $this->postJson($this->promoUrl.'/vouchers', [...$this->promoPayload, 'code' => ' uji-10 ', 'max_uses' => 1], $this->promoHeaders)
        ->assertCreated()->assertJsonPath('code', 'UJI-10')->json('id');
    $body = [...$this->promoSale, 'voucher_code' => 'uji-10'];
    $order = $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertOk();
    $this->postJson($this->promoPos.'/checkout', [...$body, 'request_id' => str_repeat('c', 32)], $this->promoHeaders)->assertUnprocessable();
    $this->postJson($this->promoPos.'/orders/'.$order.'/reverse', ['request_id' => str_repeat('d', 32), 'reason' => 'Refund uji'], $this->promoHeaders)->assertOk();
    $this->assertDatabaseHas('sales_promotions', ['id' => $id, 'used_count' => 1]);
    $this->assertDatabaseHas('cashflow_entries', ['order_id' => $order, 'source' => 'refund', 'amount_minor' => 9005]);
});

test('minimum, maximum, schedule, active status and branch limit promotion eligibility', function () {
    $id = $this->postJson($this->promoUrl.'/discounts', [...$this->promoPayload, 'value' => '100', 'max_discount' => '15.01', 'min_purchase' => '101'], $this->promoHeaders)->assertCreated()->json('id');
    $body = [...$this->promoSale, 'discount_id' => $id];
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertUnprocessable()->assertJsonValidationErrors('promotion');
    $this->putJson($this->promoUrl.'/discounts/'.$id, [...$this->promoPayload, 'value' => '100', 'max_discount' => '15.01'], $this->promoHeaders)->assertOk();
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('total_minor', 8504);
    $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertConflict()->assertJsonPath('total_minor', 8504);
    $this->assertDatabaseHas('sales_promotions', ['id' => $id, 'used_count' => 0]);
    foreach ([['is_active' => false], ['start_date' => '2099-01-01T00:00'], ['end_date' => '2000-01-01T00:00']] as $change) {
        $this->putJson($this->promoUrl.'/discounts/'.$id, [...$this->promoPayload, ...$change], $this->promoHeaders)->assertOk();
        $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertUnprocessable();
    }
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/promotions/'.$other.'/discounts', $this->promoHeaders)->assertNotFound();
    $this->actingAs($this->promoStaff)->getJson($this->promoUrl.'/discounts', $this->promoHeaders)->assertForbidden();
    $this->postJson($this->promoUrl.'/discounts', $this->promoPayload, $this->promoHeaders)->assertForbidden();
});

test('invalid promotions, stacked promotions and failed payments do not consume a quota', function () {
    $this->postJson($this->promoUrl.'/discounts', [...$this->promoPayload, 'value' => '100.01'], $this->promoHeaders)->assertUnprocessable()->assertJsonValidationErrors('value');
    $this->postJson($this->promoUrl.'/vouchers', [...$this->promoPayload, 'code' => 'A B'], $this->promoHeaders)->assertUnprocessable()->assertJsonValidationErrors('code');
    $id = $this->postJson($this->promoUrl.'/discounts', $this->promoPayload, $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson($this->promoPos.'/quote', [...$this->promoSale, 'discount_id' => $id, 'voucher_code' => 'ANY'], $this->promoHeaders)->assertUnprocessable();
    $this->postJson($this->promoPos.'/checkout', [...$this->promoSale, 'discount_id' => $id, 'method' => 'cash', 'received_amount' => '1'], $this->promoHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseHas('sales_promotions', ['id' => $id, 'used_count' => 0]);
});

test('selected product promotions discount only eligible lines and retain snapshots after deletion', function (string $kind) {
    $product = $this->promoSale['items'][0]['product_id'];
    $category = DB::table('products')->where('id', $product)->value('category_id');
    $extra = $this->postJson('/api/v1/catalog/'.$this->promoMerchant.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Tanpa promo', 'sku' => 'NO-PROMO', 'category_id' => $category, 'selling_price' => '200', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $this->promoHeaders)->assertCreated()->json('id');
    $payload = [...$this->promoPayload, 'product_scope' => 'selected', 'product_ids' => [$product], ...($kind === 'vouchers' ? ['code' => 'PILIH10'] : [])];
    $this->postJson($this->promoUrl.'/'.$kind, [...$payload, 'product_ids' => []], $this->promoHeaders)->assertUnprocessable()->assertJsonValidationErrors('product_ids');
    $this->postJson($this->promoUrl.'/'.$kind, [...$payload, 'product_ids' => [999999]], $this->promoHeaders)->assertUnprocessable()->assertJsonValidationErrors('product_ids.0');
    $id = $this->postJson($this->promoUrl.'/'.$kind, $payload, $this->promoHeaders)->assertCreated()->assertJsonPath('product_ids.0', $product)->json('id');
    $body = [...$this->promoSale, 'items' => [...$this->promoSale['items'], ['product_id' => $extra, 'quantity' => 1, 'addon_ids' => []]], 'expected_total_minor' => 29005,
        ...($kind === 'vouchers' ? ['voucher_code' => 'PILIH10'] : ['discount_id' => $id])];
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertOk()->assertJsonPath('discount_minor', 1000)->assertJsonPath('total_minor', 29005)->assertJsonPath('promotion.eligible_subtotal_minor', 10005);
    $this->postJson($this->promoPos.'/quote', [...$body, 'items' => [['product_id' => $extra, 'quantity' => 1, 'addon_ids' => []]]], $this->promoHeaders)->assertUnprocessable();
    $order = $this->postJson($this->promoPos.'/checkout', $body, $this->promoHeaders)->assertCreated()->json('id');
    $this->deleteJson($this->promoUrl.'/'.$kind.'/'.$id, [], $this->promoHeaders)->assertNoContent();
    $this->getJson($this->promoUrl.'/'.$kind, $this->promoHeaders)->assertOk()->assertJsonCount(0, 'records.data');
    $this->postJson($this->promoPos.'/quote', $body, $this->promoHeaders)->assertUnprocessable();
    $this->getJson($this->promoPos.'/orders/'.$order, $this->promoHeaders)->assertOk()->assertJsonPath('discount_minor', 1000)->assertJsonPath('promotion.product_scope', 'selected');
    $this->assertDatabaseHas('sales_promotions', ['id' => $id, 'used_count' => 1]);
})->with(['discounts', 'vouchers']);

test('selected product fixed discount is capped and minimum uses only eligible purchases', function () {
    $product = $this->promoSale['items'][0]['product_id'];
    $payload = [...$this->promoPayload, 'product_scope' => 'selected', 'product_ids' => [$product], 'type' => 'fixed', 'value' => '500'];
    $id = $this->postJson($this->promoUrl.'/discounts', $payload, $this->promoHeaders)->assertCreated()->json('id');
    $this->postJson($this->promoPos.'/quote', [...$this->promoSale, 'discount_id' => $id], $this->promoHeaders)->assertOk()->assertJsonPath('discount_minor', 10005)->assertJsonPath('total_minor', 0);
    $this->putJson($this->promoUrl.'/discounts/'.$id, [...$payload, 'min_purchase' => '101'], $this->promoHeaders)->assertOk();
    $this->postJson($this->promoPos.'/quote', [...$this->promoSale, 'discount_id' => $id], $this->promoHeaders)->assertUnprocessable();
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->deleteJson('/api/v1/promotions/'.$other.'/discounts/'.$id, [], $this->promoHeaders)->assertNotFound();
    $this->actingAs($this->promoStaff)->deleteJson($this->promoUrl.'/discounts/'.$id, [], $this->promoHeaders)->assertForbidden();
});
