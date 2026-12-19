<?php

use App\Domains\Ai\CatalogTranslations;
use App\Domains\Operations\FulfillmentPackaging;
use App\Domains\Operations\InventoryValuation;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\PlatformSettings;
use App\Jobs\TranslateCatalog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaOperationsDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->shop = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->tenant = (int) DB::table('merchants')->where('id', $this->shop)->value('tenant_id');
    $this->h = ['Origin' => 'http://localhost'];
    $this->actingAs($this->owner)->withSession(['merchant_id' => $this->shop]);
    $this->cat = $this->postJson('/api/v1/catalog/'.$this->shop.'/categories', ['name' => 'Operations fixture', 'parent_id' => null], $this->h)->assertCreated()->json('id');
});
function opsProduct($t, array $extra = []): int
{
    return $t->postJson('/api/v1/catalog/'.$t->shop.'/products', array_replace(['name' => 'Menu fixture', 'sku' => 'OPS-'.bin2hex(random_bytes(3)), 'category_id' => $t->cat, 'type' => 'retail', 'selling_price' => '100', 'cost_price' => '20', 'opening_stock' => 100, 'is_active' => true, 'configuration' => ['packaging' => [['fulfillment' => 'dine_in', 'inventory_item_id' => null, 'quantity' => '1'], ['fulfillment' => 'takeaway', 'inventory_item_id' => null, 'quantity' => '1']]]], $extra), $t->h)->assertCreated()->json('id');
}
function opsSale($t, int $product, int $quantity = 1): array
{
    $t->postJson('/api/v1/cash/'.$t->shop.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Fixture', 'opening_amount' => '0'], $t->h);
    $items = [['product_id' => $product, 'quantity' => $quantity, 'addon_ids' => []]];
    $quote = $t->postJson('/api/v1/pos/'.$t->shop.'/quote', ['items' => $items, 'fulfillment' => 'takeaway'], $t->h)->assertOk()->json();

    return $t->postJson('/api/v1/pos/'.$t->shop.'/checkout', ['request_id' => bin2hex(random_bytes(16)), 'items' => $items, 'fulfillment' => 'takeaway', 'method' => 'cash', 'paid' => true, 'received_amount' => (string) ($quote['total_minor'] / 100), 'expected_total_minor' => $quote['total_minor']], $t->h)->assertCreated()->json();
}
test('fulfillment mapping is required and cashier input cannot override automatic packaging', function () {
    $p = opsProduct($this, ['configuration' => []]);
    $body = ['items' => [['product_id' => $p, 'quantity' => 1, 'addon_ids' => []]]];
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', $body, $this->h)->assertUnprocessable();
    $plate = DB::table('inventory_items')->insertGetId(['merchant_id' => $this->shop, 'name' => 'Plate', 'kind' => 'packaging', 'unit' => 'pcs', 'is_asset' => true, 'selling_price' => 0, 'cost_price' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $box = DB::table('inventory_items')->insertGetId(['merchant_id' => $this->shop, 'name' => 'Box', 'kind' => 'packaging', 'unit' => 'pcs', 'is_asset' => false, 'selling_price' => 5, 'cost_price' => 2, 'created_at' => now(), 'updated_at' => now()]);
    app(FulfillmentPackaging::class)->save($this->shop, $p, 0, [['fulfillment' => 'dine_in', 'inventory_item_id' => $plate, 'quantity' => 1], ['fulfillment' => 'takeaway', 'inventory_item_id' => $box, 'quantity' => 1, 'price_included' => false]]);
    $body['items'][0]['packaging_id'] = $plate;
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', [...$body, 'fulfillment' => 'takeaway'], $this->h)->assertOk()->assertJsonPath('subtotal_minor', 10500)->assertJsonPath('lines.0.packaging_item_id', $box);
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', [...$body, 'fulfillment' => 'dine_in'], $this->h)->assertOk()->assertJsonPath('subtotal_minor', 10000)->assertJsonPath('lines.0.unit_cost_minor', 2000);
});
test('recipe cost uses ingredient units and preserves transaction cost when price changes', function () {
    $p = opsProduct($this, ['type' => 'recipe']);
    $i = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Beans', 'unit' => 'g', 'cost_price' => '0.25'], $this->h)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $i)->update(['stock_units' => 10000000]);
    $this->putJson('/api/v1/operations/'.$this->shop.'/recipe-books/'.$p, ['components' => [['inventory_item_id' => $i, 'quantity' => '20']]], $this->h)->assertOk();
    $sale = opsSale($this, $p, 2);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale['id'], 'unit_cost_minor' => 500]);
    DB::table('inventory_items')->where('id', $i)->update(['cost_price' => '1']);
    $report = $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertOk()->json('data.0');
    expect($report['quantity'])->toBe(2)->and($report['order_count'])->toBe(1)->and($report['cost_minor'])->toBe(1000)->and($report['gross_profit_minor'])->toBe(19000);
    DB::table('inventory_items')->where('id', $i)->update(['cost_price' => null]);
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', ['items' => [['product_id' => $p, 'quantity' => 1, 'addon_ids' => []]]], $this->h)->assertUnprocessable();
});
test('kitchen completes whole orders atomically and moves them to history with one combined ticket', function () {
    $p = opsProduct($this);
    $sale = opsSale($this, $p, 3);
    $url = '/api/v1/kitchen/'.$this->shop.'/orders/'.$sale['id'].'/complete';
    $this->getJson('/api/v1/kitchen/'.$this->shop, $this->h)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.total_minor')->assertJsonMissingPath('data.0.lines.0.unit_cost_minor');
    $this->putJson($url, ['version' => 8], $this->h)->assertConflict();
    $this->putJson($url, ['version' => 0], $this->h)->assertConflict();
    $line = DB::table('sales_order_lines')->where('order_id', $sale['id'])->value('id');
    $this->putJson('/api/v1/kitchen/'.$this->shop.'/orders/'.$sale['id'].'/lines/'.$line.'/progress', ['ready_quantity' => 3, 'version' => 0], $this->h)->assertOk();
    $this->putJson($url, ['version' => 1], $this->h)->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('lines.0.ready_quantity', 3);
    $this->putJson($url, ['version' => 0], $this->h)->assertConflict();
    $this->getJson('/api/v1/kitchen/'.$this->shop, $this->h)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/kitchen/'.$this->shop.'?history=1', $this->h)->assertOk()->assertJsonCount(1, 'data');
    $this->get('/kitchen-ticket/'.$this->shop.'/'.$sale['id'])->assertOk()->assertDontSee('Rp')->assertDontSee('CETAK ULANG')->assertSee('3 ×');
    $this->get('/kitchen-ticket/'.$this->shop.'/'.$sale['id'])->assertOk()->assertSee('CETAK ULANG');
    DB::table('sales_orders')->where('id', $sale['id'])->update(['payment_status' => 'pending', 'status' => 'queued', 'kitchen_completed_at' => null, 'kitchen_version' => 2]);
    $this->putJson($url, ['version' => 2], $this->h)->assertConflict();
});
test('read notifications disappear without deleting the audit event and stay user scoped', function () {
    $p = opsProduct($this);
    $sale = opsSale($this, $p);
    $id = DB::table('order_status_events')->insertGetId(['order_id' => $sale['id'], 'status' => 'awaiting_verification', 'created_at' => now()]);
    $this->getJson('/api/v1/order-notifications/'.$this->shop, $this->h)->assertOk()->assertJsonCount(1, 'records');
    $this->postJson('/api/v1/order-notifications/'.$this->shop.'/read', ['cursor' => $id, 'order_id' => $sale['id']], $this->h)->assertNoContent();
    $this->getJson('/api/v1/order-notifications/'.$this->shop, $this->h)->assertOk()->assertJsonCount(0, 'records')->assertJsonPath('unread', 0);
    $this->assertDatabaseHas('order_status_events', ['id' => $id]);
});
test('staff-created customer receives default PIN and changing it invalidates the prior secret', function () {
    $c = $this->postJson('/api/v1/operations/'.$this->shop.'/customers', ['name' => 'Customer fixture', 'phone' => '081234567890'], $this->h)->assertCreated()->json('id');
    expect(Hash::check('123456', DB::table('customers')->where('id', $c)->value('pin_hash')))->toBeTrue();
    app(UniversalMenu::class)->ensure($this->shop);
    $l = DB::table('public_menu_links')->where('merchant_id', $this->shop)->where('default_slot', 1)->first();
    $token = Crypt::decryptString($l->token_ciphertext);
    $url = '/api/v1/customer/'.$token;
    $this->postJson($url.'/login', ['phone' => '081234567890', 'pin' => '123456'], $this->h)->assertOk();
    $this->postJson($url.'/pin', ['old_pin' => '123456', 'pin' => '654321', 'pin_confirmation' => '654321'], $this->h)->assertOk();
    $this->postJson($url.'/login', ['phone' => '081234567890', 'pin' => '123456'], $this->h)->assertUnprocessable();
    expect(Hash::check('654321', DB::table('customers')->where('id', $c)->value('pin_hash')))->toBeTrue();
});
test('assets reuse packaging inventory without consuming stock during sales and retain history', function () {
    $a = $this->postJson('/api/v1/assets/'.$this->shop, ['name' => 'Asset plate', 'good' => 10, 'cost_price' => '15000', 'reason' => 'Initial'], $this->h)->assertOk()->json('id');
    $p = opsProduct($this);
    app(FulfillmentPackaging::class)->save($this->shop, $p, 0, [['fulfillment' => 'dine_in', 'inventory_item_id' => $a, 'quantity' => 1], ['fulfillment' => 'takeaway', 'inventory_item_id' => $a, 'quantity' => 1]]);
    opsSale($this, $p, 2);
    $this->assertDatabaseHas('inventory_items', ['id' => $a, 'stock_units' => 100000]);
    $this->getJson('/api/v1/assets/'.$this->shop.'/'.$a.'/history', $this->h)->assertOk()->assertJsonCount(1, 'data');
    $other = DB::table('merchants')->where('id', '!=', $this->shop)->value('id');
    $this->getJson('/api/v1/assets/'.$other, $this->h)->assertNotFound();
});
test('automatic discounts choose best item promotion while voucher replaces them once', function () {
    $p = opsProduct($this);
    $p2 = opsProduct($this);
    foreach ([['All', null, 'discounts', 'all', 1000], ['Selected', null, 'discounts', 'selected', 2000], ['Voucher', 'SAVE', 'vouchers', 'all', 500]] as [$name,$code,$kind,$scope,$value]) {
        DB::table('sales_promotions')->insert(['merchant_id' => $this->shop, 'name' => $name, 'code' => $code, 'kind' => $kind, 'type' => 'percentage', 'product_scope' => $scope, 'product_ids' => $scope === 'all' ? null : json_encode([$p]), 'value_units' => $value, 'rules_version' => 3, 'is_active' => true, 'min_purchase_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }$body = ['items' => [['product_id' => $p, 'quantity' => 1, 'addon_ids' => []], ['product_id' => $p2, 'quantity' => 1, 'addon_ids' => []]]];
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', $body, $this->h)->assertOk()->assertJsonPath('discount_minor', 3000);
    $this->postJson('/api/v1/pos/'.$this->shop.'/quote', [...$body, 'voucher_code' => 'SAVE'], $this->h)->assertOk()->assertJsonPath('discount_minor', 1000)->assertJsonCount(1, 'applied_promotions');
});

test('kitchen-only staff can subscribe and see preparation without financial access', function () {
    $p = opsProduct($this);
    opsSale($this, $p);
    $staff = User::factory()->create();
    DB::table('merchant_memberships')->insert(['tenant_id' => $this->tenant, 'merchant_id' => $this->shop, 'user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
    $previous = getPermissionsTeamId();
    setPermissionsTeamId($this->shop);
    foreach (['kitchen.view', 'kitchen.update', 'kitchen.print'] as $name) {
        Permission::findOrCreate($name, 'web');
    }$staff->givePermissionTo(['kitchen.view', 'kitchen.update', 'kitchen.print']);
    setPermissionsTeamId($previous);
    $this->actingAs($staff)->withSession(['merchant_id' => $this->shop]);
    $this->getJson('/api/v1/kitchen/'.$this->shop, $this->h)->assertOk()->assertJsonMissingPath('data.0.total_minor');
    $this->getJson('/api/v1/pos/'.$this->shop.'/orders', $this->h)->assertForbidden();
    $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertForbidden();
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'fixture', 'broadcasting.connections.reverb.secret' => 'fixture', 'broadcasting.connections.reverb.app_id' => 'fixture']);
    require base_path('routes/channels.php');
    $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-stores.'.$this->shop.'.orders'], $this->h)->assertOk();
    $other = DB::table('merchants')->where('id', '!=', $this->shop)->value('id');
    $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-stores.'.$other.'.orders'], $this->h)->assertForbidden();
});
test('product report reverses cost on refund date and flags incomplete historical cost', function () {
    $p = opsProduct($this);
    $sale = opsSale($this, $p, 2);
    $before = $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertOk()->json('data.0');
    expect($before['cost_minor'])->toBe(4000)->and($before['gross_profit_minor'])->toBe(16000);
    $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$sale['id'].'/reverse', ['request_id' => str_repeat('c', 32), 'reason' => 'Refund fixture'], $this->h)->assertOk();
    $after = $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertOk()->json('data.0');
    expect($after['revenue_minor'])->toBe(0)->and($after['cost_minor'])->toBe(0)->and($after['gross_profit_minor'])->toBe(0);
    DB::table('sales_order_lines')->where('order_id', $sale['id'])->update(['cost_snapshot' => null]);
    $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertOk()->assertJsonPath('unknown_cost_orders', 1);
});
test('global and selected promotion scopes save multiple products and minimum excludes noneligible products', function () {
    $p = opsProduct($this);
    $p2 = opsProduct($this);
    $p3 = opsProduct($this);
    $url = '/api/v1/promotions/'.$this->shop.'/discounts';
    $body = ['name' => 'Multiple menu', 'type' => 'fixed', 'value' => '20', 'min_purchase' => '200', 'product_scope' => 'selected', 'product_ids' => [$p, $p2], 'is_active' => true];
    $this->postJson($url, $body, $this->h)->assertCreated();
    $quote = '/api/v1/pos/'.$this->shop.'/quote';
    $item = fn ($id) => ['product_id' => $id, 'quantity' => 1, 'addon_ids' => []];
    $this->postJson($quote, ['items' => [$item($p), $item($p3)]], $this->h)->assertOk()->assertJsonPath('discount_minor', 0);
    $this->postJson($quote, ['items' => [$item($p), $item($p2)]], $this->h)->assertOk()->assertJsonPath('discount_minor', 2000);
});

test('operations sandbox seeding preserves edited costs balances and transactions on rerun', function () {
    $this->seed(KasirAjaSaasSeeder::class);
    Storage::fake('local');
    $platform = User::where('is_platform_admin', true)->firstOrFail();
    $this->actingAs($platform);
    $sandbox = $this->postJson('/api/v1/platform/sandbox', [], $this->h)->assertOk()->json();
    $merchant = $sandbox['merchant']['id'];
    $item = DB::table('inventory_items')->where('merchant_id', $merchant)->where('kind', 'ingredients')->firstOrFail();
    DB::table('inventory_items')->where('id', $item->id)->update(['cost_price' => null, 'stock_units' => 12345]);
    $count = DB::table('sales_orders')->count();
    $assets = DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->count();
    app(KasirAjaOperationsDemoSeeder::class)->populate($merchant);
    $this->assertDatabaseHas('inventory_items', ['id' => $item->id, 'cost_price' => null, 'stock_units' => 12345]);
    expect(DB::table('sales_orders')->count())->toBe($count)->and(DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->count())->toBe($assets);
});

test('historical discount snapshots are allocated for reports without rewriting old transaction lines', function () {
    $p = opsProduct($this);
    $sale = opsSale($this, $p, 2);
    DB::table('sales_orders')->where('id', $sale['id'])->update(['discount_minor' => 1000, 'promotion_snapshot' => json_encode(['product_scope' => 'selected', 'product_ids' => [$p], 'discount_minor' => 1000])]);
    $this->getJson('/api/v1/reports/'.$this->shop.'/products?q=Menu', $this->h)->assertOk()->assertJsonPath('data.0.revenue_minor', 19000);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale['id'], 'discount_minor' => 0]);
});

test('bill and kitchen ticket use the same current store paper width even for an existing order', function (int $width) {
    $p = opsProduct($this);
    $sale = opsSale($this, $p);
    $this->putJson('/api/v1/checkout-settings/'.$this->shop, ['tax_enabled' => false, 'tax_rate' => '0', 'receipt_width' => $width, 'qris_mode' => 'manual'], $this->h)->assertOk()->assertJsonPath('receipt_width', $width);
    $this->get('/kitchen-ticket/'.$this->shop.'/'.$sale['id'])->assertOk()->assertSee('main{width:'.$width.'mm', false)->assertDontSee('Rp');
    $this->get('/bills/'.$this->shop.'/'.$sale['id'])->assertOk()->assertSee('main{width:'.$width.'mm', false);
})->with([58, 80]);

test('asset audit moves good damaged repaired and lost balances without direct rewriting', function () {
    $url = '/api/v1/assets/'.$this->shop;
    $body = ['name' => 'Audit fixture', 'good' => 10, 'cost_price' => '25000', 'reason' => 'Initial'];
    $this->postJson($url, [...$body, 'asset_damaged' => 2], $this->h)->assertUnprocessable();
    $this->postJson($url, [...$body, 'asset_location' => 'Bar'], $this->h)->assertUnprocessable();
    $id = $this->postJson($url, $body, $this->h)->assertOk()->json('id');
    $this->putJson($url.'/'.$id, $body, $this->h)->assertUnprocessable();
    $audit = $url.'/'.$id.'/audit';
    $this->postJson($audit, ['action' => 'damage', 'quantity' => 3, 'reason' => 'Pecah'], $this->h)->assertOk()->assertJsonPath('stock_units', 70000)->assertJsonPath('asset_damaged', 3);
    $this->postJson($audit, ['action' => 'repair', 'quantity' => 1, 'reason' => 'Diperbaiki'], $this->h)->assertOk()->assertJsonPath('stock_units', 80000)->assertJsonPath('asset_damaged', 2);
    $this->postJson($audit, ['action' => 'loss', 'source' => 'damaged', 'quantity' => 2, 'reason' => 'Tidak ditemukan'], $this->h)->assertOk()->assertJsonPath('asset_damaged', 0)->assertJsonPath('asset_missing', 2);
    $this->postJson($audit, ['action' => 'loss', 'quantity' => 9, 'reason' => 'Invalid'], $this->h)->assertUnprocessable();
    $this->postJson($audit, ['action' => 'add', 'quantity' => 2, 'reason' => 'Pembelian'], $this->h)->assertOk()->assertJsonPath('stock_units', 100000);
    $this->getJson($url.'/'.$id.'/history', $this->h)->assertOk()->assertJsonCount(5, 'data');
    $other = DB::table('merchants')->where('id', '!=', $this->shop)->value('id');
    $this->postJson('/api/v1/assets/'.$other.'/'.$id.'/audit', ['action' => 'loss', 'quantity' => 1, 'reason' => 'Invalid tenant'], $this->h)->assertNotFound();
});

test('custom product tags round trip normalize duplicates and remain visible in sale catalog', function () {
    $p = opsProduct($this, ['custom_tags' => [' Baru ', 'baru', 'Favorit keluarga']]);
    $this->getJson('/api/v1/catalog/'.$this->shop.'/products/'.$p, $this->h)->assertOk()->assertJsonPath('custom_tags', ['Baru', 'Favorit keluarga']);
    expect(json_decode(DB::table('products')->where('id', $p)->value('custom_tags'), true))->toBe(['Baru', 'Favorit keluarga']);
});

test('product sales always identify variants and chart totals include every variant', function () {
    $p = opsProduct($this, ['has_variants' => true, 'configuration' => ['packaging' => noPackagingFixture()['packaging'], 'variants' => [
        ['name' => 'M', 'sku' => 'VAR-M', 'selling_price' => '100', 'cost_price' => '20', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 10],
        ['name' => 'L', 'sku' => 'VAR-L', 'selling_price' => '120', 'cost_price' => '30', 'is_active' => true, 'custom_configuration' => false, 'opening_stock' => 10],
    ]]]);
    $this->postJson('/api/v1/cash/'.$this->shop.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Fixture', 'opening_amount' => '0'], $this->h)->assertCreated();
    $variants = DB::table('product_variants')->where('product_id', $p)->orderByDesc('name')->pluck('id')->all();
    $items = [['product_id' => $p, 'variant_id' => $variants[0], 'quantity' => 2, 'addon_ids' => []], ['product_id' => $p, 'variant_id' => $variants[1], 'quantity' => 1, 'addon_ids' => []]];
    $quote = $this->postJson('/api/v1/pos/'.$this->shop.'/quote', ['items' => $items], $this->h)->assertOk()->json();
    $this->postJson('/api/v1/pos/'.$this->shop.'/checkout', ['request_id' => str_repeat('b', 32), 'items' => $items, 'method' => 'cash', 'paid' => true, 'received_amount' => (string) ($quote['total_minor'] / 100), 'expected_total_minor' => $quote['total_minor']], $this->h)->assertCreated();
    $report = $this->getJson('/api/v1/reports/'.$this->shop.'/products?variants=0', $this->h)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('chart.0.quantity', 3)->json();
    expect(array_column($report['data'], 'variant_name'))->toBe(['M', 'L']);
    $this->getJson('/api/v1/insights/'.$this->shop.'/reports', $this->h)->assertOk()->assertJsonPath('totals.cost_minor', 6000)->assertJsonPath('totals.unknown_cost_count', 0);
    $order = DB::table('sales_orders')->where('merchant_id', $this->shop)->first();
    $this->get('/kitchen-ticket/'.$this->shop.'/'.$order->id)->assertOk()->assertSee('2 ×')->assertSee('1 ×')->assertSee('M')->assertSee('L')->assertDontSee('Rp');
});

test('weighted receipts convert litres and cartons and retain exact historical consumption value on refund', function () {
    $i = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Milk actual', 'unit' => 'ml', 'cost_price' => null], $this->h)->assertCreated()->json('id');
    $url = '/api/v1/ingredients/'.$this->shop.'/'.$i;
    $receipt = ['request_id' => str_repeat('d', 32), 'quantity' => '1', 'unit' => 'l', 'total_cost' => '31000', 'occurred_at' => '2026-12-05T10:00', 'note' => 'Milk batch'];
    $this->postJson($url.'/receipts', $receipt, $this->h)->assertCreated();
    $this->postJson($url.'/receipts', $receipt, $this->h)->assertOk();
    expect((float) DB::table('inventory_items')->where('id', $i)->value('cost_price'))->toBe(31.0);
    $p = opsProduct($this, ['type' => 'recipe']);
    $this->putJson('/api/v1/operations/'.$this->shop.'/recipe-books/'.$p, ['components' => [['inventory_item_id' => $i, 'quantity' => '0.1', 'input_unit' => 'l']]], $this->h)->assertOk()->assertJsonPath('components.0.quantity', '100.0000');
    $sale = opsSale($this, $p);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale['id'], 'unit_cost_minor' => 310000]);
    $this->postJson($url.'/receipts', [...$receipt, 'request_id' => str_repeat('e', 32), 'total_cost' => '41000'], $this->h)->assertCreated();
    $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$sale['id'].'/reverse', ['request_id' => str_repeat('f', 32), 'reason' => 'Return original milk'], $this->h)->assertOk();
    expect((float) DB::table('inventory_items')->where('id', $i)->value('stock_value'))->toBe(72000.0);
    $this->putJson($url.'/conversions', ['conversions' => [['code' => 'dus', 'base_quantity' => '12000']]], $this->h)->assertNoContent();
    $this->postJson($url.'/receipts', [...$receipt, 'request_id' => str_repeat('a', 32), 'unit' => 'dus', 'total_cost' => '372000'], $this->h)->assertCreated()->assertJsonPath('delta_units', 120000000);
    $this->postJson($url.'/receipts', [...$receipt, 'request_id' => str_repeat('b', 32), 'unit' => 'kg'], $this->h)->assertUnprocessable();
});

test('reservations enforce confirmation capacity overlaps version and customer isolation', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00:00', 'Asia/Jakarta'));
    $settings = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
    $base = '/api/v1/reservations/'.$this->shop;
    $this->putJson($base.'/settings', $settings, $this->h)->assertOk();
    $table = $this->postJson('/api/v1/operations/'.$this->shop.'/tables', ['name' => 'Reservation table', 'capacity' => 4], $this->h)->assertCreated()->json('id');
    $body = ['customer_name' => 'Reservation QA', 'starts_at' => '2026-12-06T12:00', 'party_size' => 2, 'table_id' => $table];
    $a = $this->postJson($base, $body, $this->h)->assertCreated()->json();
    $b = $this->postJson($base, $body, $this->h)->assertCreated()->json();
    $this->putJson($base.'/'.$a['id'], ['version' => 0, 'status' => 'confirmed', 'table_id' => $table], $this->h)->assertOk();
    $this->putJson($base.'/'.$b['id'], ['version' => 0, 'status' => 'confirmed', 'table_id' => $table], $this->h)->assertConflict();
    $this->putJson($base.'/'.$a['id'], ['version' => 0, 'status' => 'arrived'], $this->h)->assertConflict();
    $this->putJson($base.'/'.$a['id'], ['version' => 1, 'status' => 'no_show'], $this->h)->assertUnprocessable();
    $this->putJson($base.'/'.$a['id'], ['version' => 1, 'status' => 'cancelled'], $this->h)->assertUnprocessable();
    $this->putJson($base.'/'.$a['id'], ['version' => 1, 'status' => 'arrived'], $this->h)->assertOk();
    $this->putJson($base.'/'.$a['id'], ['version' => 2, 'status' => 'completed'], $this->h)->assertOk();
    $this->getJson($base.'?history=1', $this->h)->assertOk()->assertJsonPath('reservations.data.0.status', 'completed');
});

test('maintenance assets use a separate balance and can return to good or damaged', function () {
    $id = $this->postJson('/api/v1/assets/'.$this->shop, ['name' => 'Maintenance fixture', 'good' => 10, 'reason' => 'Initial'], $this->h)->assertOk()->json('id');
    $url = '/api/v1/assets/'.$this->shop.'/'.$id.'/audit';
    $this->postJson($url, ['action' => 'maintenance', 'source' => 'good', 'quantity' => 3, 'reason' => 'Service'], $this->h)->assertOk()->assertJsonPath('stock_units', 70000)->assertJsonPath('asset_maintenance', 3);
    $this->postJson($url, ['action' => 'finish_maintenance', 'source' => 'damaged', 'quantity' => 2, 'reason' => 'Repair not possible'], $this->h)->assertOk()->assertJsonPath('asset_damaged', 2)->assertJsonPath('asset_maintenance', 1);
    $this->postJson($url, ['action' => 'finish_maintenance', 'source' => 'good', 'quantity' => 2, 'reason' => 'Invalid'], $this->h)->assertUnprocessable();
});

test('translation jobs deduplicate tenant text and public reads use saved results without provider', function () {
    Queue::fake();
    $p = opsProduct($this, ['name' => 'Susu spesial']);
    $service = app(CatalogTranslations::class);
    $service->sync($this->tenant);
    $count = DB::table('catalog_translations')->where('tenant_id', $this->tenant)->count();
    $service->sync($this->tenant);
    expect(DB::table('catalog_translations')->where('tenant_id', $this->tenant)->count())->toBe($count);
    DB::table('users')->where('id', $this->owner->id)->update(['is_demo_account' => false]);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.base_url' => 'https://synthetic.example/v1']);
    Http::fake(function ($request) {
        $messages = $request->data()['messages'];
        $texts = json_decode($messages[1]['content'], true);
        $answer = [];
        foreach ($texts as $key => $value) {
            $answer[$key] = 'English '.$value;
        }

        return Http::response(['choices' => [['message' => ['content' => json_encode($answer)]]]]);
    });
    (new TranslateCatalog($this->tenant))->handle();
    Http::assertSentCount(1);
    expect(DB::table('ai_calls')->where('purpose', 'catalog_translation')->count())->toBe(1)->and(DB::table('ai_calls')->where('purpose', 'waiter')->count())->toBe(0);
    (new TranslateCatalog($this->tenant))->handle();
    Http::assertSentCount(1);
    app(UniversalMenu::class)->ensure($this->shop);
    $link = DB::table('public_menu_links')->where('merchant_id', $this->shop)->where('default_slot', 1)->first();
    $token = Crypt::decryptString($link->token_ciphertext);
    config(['ai.enabled' => false]);
    $read = $this->postJson('/api/v1/menu/'.$token.'/ai/translations', ['product_ids' => [$p], 'locale' => 'en'], $this->h)->assertOk()->json('translations');
    expect($read[$p.'.name'])->toBe('English Susu spesial');
    Http::assertSentCount(1);
});

test('customers can only manage their own reservation before arrival', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00:00', 'Asia/Jakarta'));
    $config = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
    $this->putJson('/api/v1/reservations/'.$this->shop.'/settings', $config, $this->h)->assertOk();
    app(UniversalMenu::class)->ensure($this->shop);
    $link = DB::table('public_menu_links')->where('merchant_id', $this->shop)->where('default_slot', 1)->first();
    $token = Crypt::decryptString($link->token_ciphertext);
    $base = '/api/v1/customer/'.$token;
    $this->postJson($base.'/reservations', ['starts_at' => '2026-12-06T12:00', 'party_size' => 2], $this->h)->assertUnauthorized();
    $this->postJson($base.'/register', ['name' => 'Reservation owner', 'phone' => '081234567890', 'pin' => '654321', 'pin_confirmation' => '654321'], $this->h)->assertCreated();
    $row = $this->postJson($base.'/reservations', ['starts_at' => '2026-12-06T12:00', 'party_size' => 2, 'customer_id' => 999999], $this->h)->assertCreated()->json();
    $this->postJson($base.'/logout', [], $this->h)->assertOk();
    $this->postJson($base.'/register', ['name' => 'Other customer', 'phone' => '081234567891', 'pin' => '654321', 'pin_confirmation' => '654321'], $this->h)->assertCreated();
    $this->getJson($base.'/reservations', $this->h)->assertOk()->assertJsonCount(0, 'data');
    $this->putJson($base.'/reservations/'.$row['id'], ['version' => 0, 'status' => 'cancelled'], $this->h)->assertNotFound();
    $this->postJson($base.'/logout', [], $this->h)->assertOk();
    $this->postJson($base.'/login', ['phone' => '081234567890', 'pin' => '654321'], $this->h)->assertOk();
    $this->putJson($base.'/reservations/'.$row['id'], ['version' => 0, 'status' => 'cancelled'], $this->h)->assertOk()->assertJsonPath('status', 'cancelled');
});

test('fractional ingredient costs round once for all portions in the finalized report', function () {
    $i = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Precise powder', 'unit' => 'g', 'cost_price' => '0.01'], $this->h)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $i)->update(['stock_units' => 100000]);
    $p = opsProduct($this, ['type' => 'recipe']);
    $this->putJson('/api/v1/operations/'.$this->shop.'/recipe-books/'.$p, ['components' => [['inventory_item_id' => $i, 'quantity' => '0.4']]], $this->h)->assertOk();
    $sale = opsSale($this, $p, 4);
    $this->assertDatabaseHas('sales_order_lines', ['order_id' => $sale['id'], 'unit_cost_minor' => 0, 'total_cost_minor' => 2]);
    $this->getJson('/api/v1/reports/'.$this->shop.'/products', $this->h)->assertOk()->assertJsonPath('data.0.cost_minor', 2);
});

test('custom packs resolve nested units and reject cycles before changing existing conversions', function () {
    $i = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Nested milk', 'unit' => 'ml', 'cost_price' => null], $this->h)->assertCreated()->json('id');
    $url = '/api/v1/ingredients/'.$this->shop.'/'.$i;
    $this->putJson($url.'/conversions', ['conversions' => [['code' => 'kotak', 'quantity' => '1', 'unit' => 'liter'], ['code' => 'dus', 'quantity' => '12', 'unit' => 'kotak']]], $this->h)->assertNoContent();
    $this->postJson($url.'/receipts', ['request_id' => str_repeat('d', 32), 'quantity' => '1', 'unit' => 'Dus', 'total_cost' => '372000', 'occurred_at' => '2026-12-05T10:00', 'note' => 'A carton of milk'], $this->h)->assertCreated()->assertJsonPath('delta_units', 120000000);
    $this->putJson($url.'/conversions', ['conversions' => [['code' => 'a', 'quantity' => '1', 'unit' => 'b'], ['code' => 'b', 'quantity' => '1', 'unit' => 'a']]], $this->h)->assertUnprocessable();
    expect(DB::table('ingredient_conversions')->where('inventory_item_id', $i)->count())->toBe(2);
});

test('maintenance permits existing reservation completion but forged status cannot change settings or create bookings', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00:00', 'Asia/Jakarta'));
    $base = '/api/v1/reservations/'.$this->shop;
    $settings = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
    $this->putJson($base.'/settings', $settings, $this->h)->assertOk();
    $table = $this->postJson('/api/v1/operations/'.$this->shop.'/tables', ['name' => 'Maintenance table', 'capacity' => 4], $this->h)->assertCreated()->json('id');
    $row = $this->postJson($base, ['customer_name' => 'Maintenance fixture', 'starts_at' => '2026-12-06T12:00', 'party_size' => 2], $this->h)->assertCreated()->json();
    $this->putJson($base.'/'.$row['id'], ['version' => 0, 'status' => 'confirmed', 'table_id' => $table], $this->h)->assertOk();
    app(PlatformSettings::class)->set('maintenance', ['enabled' => true, 'title' => 'Maintenance', 'message' => 'Maintenance fixture', 'starts_at' => null, 'ends_at' => null]);
    $this->putJson($base.'/settings', [...$settings, 'status' => 'completed'], $this->h)->assertStatus(503)->assertJsonPath('code', 'PLATFORM_MAINTENANCE');
    $this->postJson($base, ['customer_name' => 'Blocked', 'starts_at' => '2026-12-06T14:00', 'party_size' => 2, 'status' => 'arrived'], $this->h)->assertStatus(503);
    $this->putJson($base.'/'.$row['id'], ['version' => 1, 'status' => 'arrived'], $this->h)->assertOk();
    $this->putJson($base.'/'.$row['id'], ['version' => 2, 'status' => 'completed'], $this->h)->assertOk();
});

test('translation platform budget does not invoke provider when exhausted and preserves pending data', function () {
    $this->seed(KasirAjaSaasSeeder::class);
    $p = opsProduct($this, ['name' => 'New translation source']);
    DB::table('users')->where('id', $this->owner->id)->update(['is_demo_account' => false]);
    $settings = app(PlatformSettings::class);
    $settings->set('ai', [...$settings->get('ai'), 'translation_daily_limit' => 0]);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.base_url' => 'https://synthetic.example/v1']);
    Http::fake();
    try {
        (new TranslateCatalog($this->tenant))->handle();
    } catch (HttpResponseException $e) {
        expect($e->getResponse()->getStatusCode())->toBe(429);
    }
    Http::assertNothingSent();
    $this->assertDatabaseHas('products', ['id' => $p, 'name' => 'New translation source']);
    expect(DB::table('catalog_translations')->where('tenant_id', $this->tenant)->where('status', 'deferred')->count())->toBeGreaterThan(0);
});

test('simple package purchase previews server costs and creates opening stock atomically', function () {
    $base = '/api/v1/operations/'.$this->shop;
    $purchase = ['request_id' => bin2hex(random_bytes(16)), 'quantity' => '1', 'package_size' => '1000', 'package_name' => 'kotak', 'unit' => 'ml', 'total_cost' => '31000', 'occurred_at' => '2026-12-06T09:00'];
    $item = $this->postJson($base.'/ingredients', ['name' => 'Susu sederhana', 'unit' => 'ml', 'opening_purchase' => $purchase], $this->h)->assertCreated()->json('id');
    $this->assertDatabaseHas('inventory_items', ['id' => $item, 'stock_units' => 10000000, 'stock_value' => '31000']);
    $url = '/api/v1/ingredients/'.$this->shop.'/'.$item;
    $this->postJson($url.'/preview', [...$purchase, 'total_cost' => '41000'], $this->h)->assertOk()->assertJsonPath('base_quantity', '1000.0000')->assertJsonPath('purchase_unit_cost', '41.00000000')->assertJsonPath('average_unit_cost', '36.00000000');
    $this->postJson($base.'/recipe-preview', ['components' => [['inventory_item_id' => $item, 'quantity' => '100', 'input_unit' => 'ml']]], $this->h)->assertOk()->assertJsonPath('total_minor', 310000)->assertJsonPath('complete', true);
    $this->postJson($base.'/ingredients', ['name' => 'Invalid initial purchase', 'unit' => 'ml', 'opening_purchase' => [...$purchase, 'unit' => 'kg']], $this->h)->assertUnprocessable();
    $this->assertDatabaseMissing('inventory_items', ['merchant_id' => $this->shop, 'name' => 'Invalid initial purchase']);
    $this->assertDatabaseHas('ingredient_conversions', ['inventory_item_id' => $item, 'code' => 'kotak', 'base_quantity' => '1000']);
});

test('opening stock value rejects stale balances already valued stock and another merchant', function () {
    $i = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Unvalued stock', 'unit' => 'g'], $this->h)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $i)->update(['stock_units' => 1000000]);
    $url = '/api/v1/ingredients/'.$this->shop.'/'.$i.'/opening-value';
    $body = ['expected_stock_units' => 999, 'total_value' => '5000', 'reason' => 'Opening valuation'];
    $this->postJson($url, $body, $this->h)->assertConflict();
    $this->postJson($url, [...$body, 'expected_stock_units' => 1000000], $this->h)->assertNoContent();
    $this->assertDatabaseHas('inventory_items', ['id' => $i, 'cost_price' => '50', 'valuation_source' => 'opening_value_recorded']);
    $this->postJson($url, [...$body, 'expected_stock_units' => 1000000], $this->h)->assertConflict();
    $other = DB::table('merchants')->where('id', '!=', $this->shop)->value('id');
    $this->postJson('/api/v1/ingredients/'.$other.'/'.$i.'/opening-value', $body, $this->h)->assertNotFound();
});

test('available reservation times use store timezone capacity hours and confirmed bookings', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 08:20', 'Asia/Jakarta'));
    DB::table('dining_tables')->where('merchant_id', $this->shop)->update(['archived_at' => now()]);
    $table = $this->postJson('/api/v1/operations/'.$this->shop.'/tables', ['name' => 'Slot fixture', 'capacity' => 4], $this->h)->assertCreated()->json('id');
    $settings = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:10', 'close' => '12:00'], range(0, 6))];
    $base = '/api/v1/reservations/'.$this->shop;
    $this->putJson($base.'/settings', $settings, $this->h)->assertOk();
    $this->getJson($base.'/slots?date=2026-12-06&party_size=4', $this->h)->assertOk()->assertJsonPath('slots.0.label', '09:30')->assertJsonPath('slots.0.ends_at', '11:00')->assertJsonCount(3, 'slots');
    $reservation = $this->postJson($base, ['starts_at' => '2026-12-06T09:30', 'party_size' => 4, 'customer_name' => 'Slot customer'], $this->h)->assertCreated()->json();
    $this->putJson($base.'/'.$reservation['id'], ['version' => 0, 'status' => 'confirmed', 'table_id' => $table], $this->h)->assertOk();
    $this->getJson($base.'/slots?date=2026-12-06&party_size=4', $this->h)->assertOk()->assertJsonCount(0, 'slots');
    $this->getJson($base.'/slots?date=2026-12-07&party_size=5', $this->h)->assertOk()->assertJsonCount(0, 'slots');
    $link = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Slot menu'], $this->h)->assertCreated()->json();
    $token = basename($link['url']);
    $this->getJson('/api/v1/customer/'.$token.'/reservation-availability?date=2026-12-07&party_size=2', $this->h)->assertOk()->assertJsonPath('timezone', 'Asia/Jakarta')->assertJsonCount(3, 'slots');
});

test('net sales exclude tax costs and refunds and costs only reverse with stock evidence', function () {
    $this->putJson('/api/v1/checkout-settings/'.$this->shop, ['tax_enabled' => true, 'tax_rate' => '11', 'receipt_width' => '80', 'qris_mode' => 'manual'], $this->h)->assertOk();
    $p = opsProduct($this);
    $sale = opsSale($this, $p);
    $base = '/api/v1/insights/'.$this->shop.'/reports';
    $this->getJson($base, $this->h)->assertOk()->assertJsonPath('totals.sales_before_tax_minor', 10000)->assertJsonPath('totals.cost_minor', 2000)->assertJsonPath('totals.net_sales_minor', 8000)->assertJsonPath('totals.net_tax_minor', 1100);
    $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$sale['id'].'/reverse', ['request_id' => bin2hex(random_bytes(16)), 'reason' => 'Refund with stock return'], $this->h)->assertOk();
    $this->getJson($base, $this->h)->assertOk()->assertJsonPath('totals.refund_before_tax_minor', 10000)->assertJsonPath('totals.tax_refund_minor', 1100)->assertJsonPath('totals.net_sales_minor', 0);
    $this->getJson('/api/v1/assets/'.$this->shop, $this->h)->assertOk();
});

test('table-bound menu tokens cannot use any customer reservation endpoint', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00', 'Asia/Jakarta'));
    $table = $this->postJson('/api/v1/operations/'.$this->shop.'/tables', ['name' => 'QR table', 'capacity' => 4], $this->h)->assertCreated()->json('id');
    $universal = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Universal reservations'], $this->h)->assertCreated()->json();
    $fixed = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Fixed table', 'table_id' => $table], $this->h)->assertCreated()->json();
    $token = basename($universal['url']);
    $restricted = basename($fixed['url']);
    $this->postJson('/api/v1/customer/'.$token.'/register', ['name' => 'Universal customer', 'phone' => '081299887766', 'pin' => '654321', 'pin_confirmation' => '654321'], $this->h)->assertCreated();
    $base = '/api/v1/customer/'.$restricted;
    $this->getJson($base.'/reservations', $this->h)->assertForbidden();
    $this->getJson($base.'/reservation-availability?date=2026-12-07&party_size=2', $this->h)->assertForbidden();
    $this->postJson($base.'/reservations', ['starts_at' => '2026-12-07T12:00', 'party_size' => 2], $this->h)->assertForbidden();
    $this->putJson($base.'/reservations/999', ['status' => 'cancelled', 'version' => 0], $this->h)->assertForbidden();
});

test('customer schedule changes require a versioned proposal and customer acceptance with conflict recheck', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00', 'Asia/Jakarta'));
    $base = '/api/v1/reservations/'.$this->shop;
    $settings = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
    $this->putJson($base.'/settings', $settings, $this->h)->assertOk();
    $table = $this->postJson('/api/v1/operations/'.$this->shop.'/tables', ['name' => 'Proposal table', 'capacity' => 4], $this->h)->assertCreated()->json('id');
    $link = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Proposal menu'], $this->h)->assertCreated()->json();
    $token = basename($link['url']);
    $customer = '/api/v1/customer/'.$token;
    $this->postJson($customer.'/register', ['name' => 'Proposal customer', 'phone' => '081299887766', 'pin' => '654321', 'pin_confirmation' => '654321'], $this->h)->assertCreated();
    $row = $this->postJson($customer.'/reservations', ['starts_at' => '2026-12-07T12:00', 'party_size' => 2], $this->h)->assertCreated()->json();
    $this->putJson($base.'/'.$row['id'], ['status' => 'confirmed', 'version' => 0, 'table_id' => $table, 'starts_at' => '2026-12-07T14:00'], $this->h)->assertConflict();
    $proposal = ['status' => 'reschedule_proposed', 'version' => 0, 'table_id' => $table, 'starts_at' => '2026-12-07T14:00', 'reason' => 'Requested time unavailable'];
    $this->putJson($base.'/'.$row['id'], $proposal, $this->h)->assertOk()->assertJsonPath('version', 1)->assertJsonPath('starts_at', $row['starts_at'])->assertJsonPath('status', 'pending');
    $this->putJson($base.'/'.$row['id'], ['status' => 'confirmed', 'version' => 1, 'table_id' => $table], $this->h)->assertConflict();
    $this->putJson($customer.'/reservations/'.$row['id'], ['status' => 'proposal_accepted', 'version' => 0], $this->h)->assertConflict();
    // A different customer cannot accept another account's proposal.
    $this->postJson($customer.'/logout', [], $this->h)->assertOk();
    $this->postJson($customer.'/register', ['name' => 'Other customer', 'phone' => '081299887755', 'pin' => '123456', 'pin_confirmation' => '123456'], $this->h)->assertCreated();
    $this->putJson($customer.'/reservations/'.$row['id'], ['status' => 'proposal_accepted', 'version' => 1], $this->h)->assertNotFound();
    $this->postJson($customer.'/login', ['phone' => '081299887766', 'pin' => '654321'], $this->h)->assertOk();
    $blocking = $this->postJson($base, ['customer_name' => 'Phone booking', 'starts_at' => '2026-12-07T14:00', 'party_size' => 4], $this->h)->assertCreated()->json();
    $this->putJson($base.'/'.$blocking['id'], ['status' => 'confirmed', 'version' => 0, 'table_id' => $table], $this->h)->assertOk();
    $this->putJson($customer.'/reservations/'.$row['id'], ['status' => 'proposal_accepted', 'version' => 1], $this->h)->assertConflict();
    $this->assertDatabaseHas('table_reservations', ['id' => $row['id'], 'version' => 1, 'starts_at' => $row['starts_at']]);
    $this->putJson($base.'/'.$blocking['id'], ['status' => 'cancelled', 'version' => 1, 'reason' => 'Free table'], $this->h)->assertOk();
    $this->putJson($customer.'/reservations/'.$row['id'], ['status' => 'proposal_accepted', 'version' => 1], $this->h)->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('schedule_proposal', null)->assertJsonPath('version', 2)->assertJsonPath('starts_at', '2026-12-07 07:00:00');
    $this->putJson($customer.'/reservations/'.$row['id'], ['status' => 'proposal_accepted', 'version' => 2], $this->h)->assertConflict();
    $this->assertDatabaseHas('reservation_events', ['reservation_id' => $row['id'], 'status' => 'reschedule_proposed']);
});

test('unit catalogue removes aliases supports broader units and keeps historical stock unit', function () {
    $base = '/api/v1/operations/'.$this->shop;
    DB::table('inventory_units')->insertOrIgnore(['code' => 'gram', 'name' => 'Gram lama']);
    $options = $this->getJson($base.'/recipe-options', $this->h)->assertOk()->json('units');
    expect(collect($options)->where('code', 'g'))->toHaveCount(1);
    expect(collect($options)->pluck('code')->all())->not->toContain('gram');
    foreach (['ton', 'cl', 'dl', 'lusin', 'kaleng', 'dus', 'karung', 'sdm'] as $unit) {
        $this->postJson($base.'/ingredients', ['name' => 'Bahan '.$unit, 'unit' => $unit], $this->h)->assertCreated()->assertJsonPath('unit', $unit);
    }
    $item = $this->postJson($base.'/ingredients', ['name' => 'Bahan gram lama', 'unit' => 'g'], $this->h)->assertCreated()->json('id');
    DB::table('inventory_items')->where('id', $item)->update(['unit' => 'gram', 'stock_units' => 10000]);
    $this->putJson($base.'/ingredients/'.$item, ['name' => 'Bahan gram lama', 'unit' => 'g'], $this->h)->assertOk()->assertJsonPath('unit', 'gram');
    $record = DB::table('inventory_items')->where('id', $item)->first();
    expect(app(InventoryValuation::class)->quantity($record, '1', 'kg'))->toBe('1000.0000');
    $this->postJson('/api/v1/ingredients/'.$this->shop.'/'.$item.'/preview', ['quantity' => '1', 'package_size' => '1', 'unit' => 'l', 'total_cost' => '1000', 'occurred_at' => '2026-12-06T09:00'], $this->h)->assertUnprocessable();
});

test('kitchen portions update atomically allow undo and require every portion before completion', function () {
    $product = opsProduct($this);
    $sale = opsSale($this, $product, 2);
    $line = DB::table('sales_order_lines')->where('order_id', $sale['id'])->first();
    $before = DB::table('sales_orders')->where('id', $sale['id'])->first();
    $stock = DB::table('inventory_items')->where('merchant_id', $this->shop)->pluck('stock_units', 'id')->all();
    $url = '/api/v1/kitchen/'.$this->shop.'/orders/'.$sale['id'];
    $progress = $url.'/lines/'.$line->id.'/progress';
    $this->putJson($progress, ['ready_quantity' => 1, 'version' => 0], $this->h)->assertOk()->assertJsonPath('status', 'preparing')->assertJsonPath('lines.0.ready_quantity', 1);
    $this->putJson($progress, ['ready_quantity' => 2, 'version' => 0], $this->h)->assertConflict()->assertJsonPath('order.lines.0.ready_quantity', 1);
    $this->putJson($url.'/complete', ['version' => 1], $this->h)->assertConflict();
    $this->putJson($progress, ['ready_quantity' => 3, 'version' => 1], $this->h)->assertUnprocessable();
    $this->putJson($progress, ['ready_quantity' => 0, 'version' => 1], $this->h)->assertOk()->assertJsonPath('status', 'preparing');
    $this->putJson($progress, ['ready_quantity' => 2, 'version' => 2], $this->h)->assertOk()->assertJsonPath('lines.0.ready_quantity', 2);
    $this->getJson('/api/v1/pos/'.$this->shop.'/orders/'.$sale['id'], $this->h)->assertOk()->assertJsonPath('lines.0.ready_quantity', 2);
    $this->putJson($url.'/complete', ['version' => 3], $this->h)->assertOk()->assertJsonPath('status', 'ready');
    $this->putJson($progress, ['ready_quantity' => 0, 'version' => 4], $this->h)->assertConflict();
    expect(DB::table('inventory_items')->where('merchant_id', $this->shop)->pluck('stock_units', 'id')->all())->toBe($stock);
    $after = DB::table('sales_orders')->where('id', $sale['id'])->first();
    expect($after->total_minor)->toBe($before->total_minor)->and($after->stock_snapshot)->toBe($before->stock_snapshot)->and($after->payment_status)->toBe('paid');
    $this->assertDatabaseHas('order_status_events', ['order_id' => $sale['id'], 'user_id' => $this->owner->id, 'status' => 'preparing']);
});

test('kitchen portion endpoint rejects foreign lines unpaid orders and unauthorized users', function () {
    $product = opsProduct($this);
    $one = opsSale($this, $product, 2);
    $two = opsSale($this, $product);
    $line = DB::table('sales_order_lines')->where('order_id', $one['id'])->value('id');
    $url = '/api/v1/kitchen/'.$this->shop.'/orders/'.$one['id'].'/lines/'.$line.'/progress';
    $body = ['ready_quantity' => 1, 'version' => 0];
    $this->putJson('/api/v1/kitchen/'.$this->shop.'/orders/'.$two['id'].'/lines/'.$line.'/progress', $body, $this->h)->assertNotFound();
    DB::table('sales_orders')->where('id', $one['id'])->update(['payment_status' => 'pending']);
    $this->putJson($url, $body, $this->h)->assertConflict();
    $other = DB::table('merchants')->where('id', '!=', $this->shop)->value('id');
    $this->putJson('/api/v1/kitchen/'.$other.'/orders/'.$one['id'].'/lines/'.$line.'/progress', $body, $this->h)->assertNotFound();
    $staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->actingAs($staff)->putJson($url, $body, $this->h)->assertForbidden();
});

test('asset creation supplies its own opening reason and conversion preview never mutates inventory', function () {
    $asset = $this->postJson('/api/v1/assets/'.$this->shop, ['name' => 'Aset ringkas', 'good' => 3, 'cost_price' => '1000'], $this->h)->assertOk()->json('id');
    $this->assertDatabaseHas('asset_events', ['inventory_item_id' => $asset, 'reason' => 'Saldo awal aset']);
    $this->putJson('/api/v1/assets/'.$this->shop.'/'.$asset, ['name' => 'Aset diubah', 'cost_price' => '2000'], $this->h)->assertUnprocessable();
    $item = $this->postJson('/api/v1/operations/'.$this->shop.'/ingredients', ['name' => 'Susu preview', 'unit' => 'ml'], $this->h)->assertCreated()->json('id');
    $url = '/api/v1/ingredients/'.$this->shop.'/'.$item;
    $body = ['conversions' => [['code' => 'kotak', 'quantity' => '1', 'unit' => 'l'], ['code' => 'dus', 'quantity' => '12', 'unit' => 'kotak']]];
    $this->postJson($url.'/conversions/preview', $body, $this->h)->assertOk()->assertJsonPath('conversions.1.base_quantity', '12000.00000000');
    $this->assertDatabaseMissing('ingredient_conversions', ['inventory_item_id' => $item]);
    $this->assertDatabaseHas('inventory_items', ['id' => $item, 'stock_units' => 0, 'stock_value' => null]);
    $this->postJson($url.'/conversions/preview', ['conversions' => [['code' => 'dus', 'quantity' => '1', 'unit' => 'kg']]], $this->h)->assertUnprocessable();
    $this->putJson($url.'/conversions',$body,$this->h)->assertNoContent();
    $this->assertDatabaseHas('ingredient_conversions',['inventory_item_id' => $item, 'code' => 'dus', 'base_quantity' => '12000']);
});
