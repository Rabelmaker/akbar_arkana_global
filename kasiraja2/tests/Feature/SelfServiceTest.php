<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function selfFixture($t): array
{
    $t->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $t->actingAs($owner)->withSession(['merchant_id' => $branch]);
    $cat = $t->postJson('/api/v1/catalog/'.$branch.'/categories', ['name' => 'Kopi', 'parent_id' => null], $headers)->assertCreated()->json('id');
    $product = $t->postJson('/api/v1/catalog/'.$branch.'/products', ['name' => 'Kopi Susu', 'sku' => 'SELF-01', 'category_id' => $cat, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $headers)->assertCreated()->json('id');
    $menu = $t->postJson('/api/v1/menu-links/'.$branch, ['label' => 'Menu mandiri'], $headers)->assertCreated()->json('url');
    $token = basename($menu);

    return compact('owner', 'branch', 'headers', 'product', 'token');
}
function selfBody(array $f, array $extra = []): array
{
    return ['request_id' => bin2hex(random_bytes(16)), 'customer_name' => 'Nadia', 'fulfillment' => 'takeaway', 'items' => [['product_id' => $f['product'], 'quantity' => 1, 'addon_ids' => []]], 'expected_total_minor' => 10000, ...$extra];
}
function selfShift($t, array $f): void
{
    $t->postJson('/api/v1/cash/'.$f['branch'].'/shifts', ['request_id' => str_repeat('f', 32), 'name' => 'Pagi', 'opening_amount' => '1000'], $f['headers'])->assertCreated();
}

test('customer registration and PIN session are branch scoped and do not change cashier identity', function () {
    $f = selfFixture($this);
    extract($f);
    $url = '/api/v1/customer/'.$token;
    $this->postJson($url.'/register', ['name' => 'Rina', 'phone' => '081234567890', 'pin' => '123456', 'pin_confirmation' => '123456'], $headers)->assertCreated();
    $this->getJson($url.'/wallet', $headers)->assertOk()->assertJsonPath('customer.name', 'Rina');
    $this->getJson('/api/v1/session', $headers)->assertOk()->assertJsonPath('id', $owner->id);
    $this->postJson($url.'/logout', [], $headers)->assertOk();
    $this->getJson($url.'/wallet', $headers)->assertUnauthorized();
    $this->postJson($url.'/login', ['phone' => '+6281234567890', 'pin' => '000000'], $headers)->assertUnprocessable();
    $this->postJson($url.'/login', ['phone' => '6281234567890', 'pin' => '123456'], $headers)->assertOk();
    $this->postJson($url.'/register', ['name' => 'Palsu', 'phone' => '081234567890', 'pin' => '111111', 'pin_confirmation' => '111111'], $headers)->assertConflict();
    $this->assertDatabaseCount('customers', 1);
    expect(DB::table('customers')->first()->pin_hash)->not->toBe('123456');
});

test('public checkout reserves stock without a cashier shift and expires exactly once', function () {
    $f = selfFixture($this);
    extract($f);
    $body = selfBody($f);
    $url = '/api/v1/menu/'.$token.'/checkout';
    $o = $this->postJson($url, $body, $headers)->assertCreated()->assertJsonPath('status', 'awaiting_payment')->json();
    $this->postJson($url, $body, $headers)->assertOk()->assertJsonPath('id', $o['id']);
    $this->assertDatabaseCount('sales_orders', 1);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.stock_units', 90000);
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->assertDatabaseCount('stock_reservations', 1);
    $this->travel(16)->minutes();
    $track = '/api/v1/self-order/'.basename($o['tracking_url']);
    $this->getJson($track, $headers)->assertOk()->assertJsonPath('status', 'cancelled');
    $this->getJson($track, $headers)->assertOk();
    $this->assertDatabaseCount('stock_reservations', 0);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.stock_units', 100000);
});

test('public QRIS split requires every proof verified before processing and records each payment once', function () {
    Storage::fake('local');
    $f = selfFixture($this);
    extract($f);
    selfShift($this, $f);
    $this->post('/api/v1/merchant-profile/'.$branch.'/payment-qr', ['qr' => UploadedFile::fake()->image('qr.png', 256, 256)], $headers)->assertOk();
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated()->json();
    $track = basename($o['tracking_url']);
    $split = ['request_id' => str_repeat('a', 32), 'mode' => 'amount', 'parts' => [['label' => 'Saya', 'amount_minor' => 4000], ['label' => 'Teman', 'amount_minor' => 6000]]];
    $o = $this->postJson('/api/v1/self-order/'.$track.'/split', $split, $headers)->assertOk()->json();
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$o['id'].'/status', ['status' => 'preparing'], $headers)->assertConflict();
    foreach ($o['parts'] as $index => $part) {
        $p = '/api/v1/pay-part/'.$part['token'];
        $this->postJson($p.'/begin', ['request_id' => str_repeat((string) ($index + 1), 32), 'expected_amount_minor' => $part['amount_minor']], $headers)->assertOk();
        $this->post($p.'/proof', ['request_id' => str_repeat((string) ($index + 3), 32), 'proof' => UploadedFile::fake()->image('proof.png', 300, 400)], $headers)->assertOk();
        $this->assertDatabaseHas('sales_orders', ['id' => $o['id'], 'payment_status' => 'pending']);
        $pay = ['request_id' => str_repeat((string) ($index + 5), 32), 'method' => 'qris_static', 'approve' => true];
        $endpoint = '/api/v1/pos/'.$branch.'/orders/'.$o['id'].'/parts/'.$part['id'].'/pay';
        $this->postJson($endpoint, $pay, $headers)->assertOk();
        $this->postJson($endpoint, $pay, $headers)->assertOk();
        if (! $index) {
            $this->getJson('/api/v1/self-order/'.$track, $headers)->assertOk()->assertJsonPath('payment_status', 'pending');
        }
    }
    $this->getJson('/api/v1/self-order/'.$track, $headers)->assertOk()->assertJsonPath('payment_status', 'paid')->assertJsonPath('status', 'queued');
    $this->assertDatabaseCount('cashflow_entries', 2);
    expect((int) DB::table('cashflow_entries')->sum('amount_minor'))->toBe(10000);
    $this->assertDatabaseCount('stock_reservations', 0);
    $this->get('/self-bill/'.$track)->assertOk();
});

test('cashier split supports mixed tender and full refund without duplicate stock or money', function () {
    $f = selfFixture($this);
    extract($f);
    selfShift($this, $f);
    $pos = '/api/v1/pos/'.$branch;
    $id = $this->postJson($pos.'/checkout', [...selfBody($f), 'method' => 'cash', 'paid' => false], $headers)->assertCreated()->json('id');
    $o = $this->postJson($pos.'/orders/'.$id.'/split', ['request_id' => str_repeat('a', 32), 'mode' => 'amount', 'parts' => [['label' => 'Tunai', 'amount_minor' => 3000], ['label' => 'Transfer', 'amount_minor' => 7000]]], $headers)->assertOk()->json();
    foreach ($o['parts'] as $i => $p) {
        $this->postJson($pos.'/orders/'.$id.'/parts/'.$p['id'].'/pay', ['request_id' => str_repeat((string) ($i + 1), 32), 'method' => $i ? 'transfer' : 'cash', 'received_amount' => $i ? null : '50'], $headers)->assertOk();
    }
    $this->getJson($pos.'/orders/'.$id, $headers)->assertOk()->assertJsonPath('method', 'mixed')->assertJsonPath('payment_status', 'paid');
    $this->postJson($pos.'/orders/'.$id.'/reverse', ['request_id' => str_repeat('b', 32), 'reason' => 'Batal semua'], $headers)->assertOk();
    $this->assertDatabaseCount('cashflow_entries', 4);
    $this->getJson($pos.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.stock_units', 100000);
});

test('cashier PIN activation is single use expires and resets an existing account without losing history', function () {
    $f = selfFixture($this);
    extract($f);
    $url = '/api/v1/customer/'.$token;
    $this->postJson($url.'/register', ['name' => 'Rina', 'phone' => '081234567890', 'pin' => '123456', 'pin_confirmation' => '123456'], $headers)->assertCreated();
    $id = DB::table('customers')->value('id');
    $link = $this->postJson('/api/v1/loyalty/'.$branch.'/customers/'.$id.'/pin-activation', [], $headers)->assertOk()->json('url');
    $code = basename($link);
    $this->postJson('/api/v1/customer-access/'.$code, ['pin' => '654321', 'pin_confirmation' => '654321'], $headers)->assertOk();
    $this->postJson('/api/v1/customer-access/'.$code, ['pin' => '999999', 'pin_confirmation' => '999999'], $headers)->assertGone();
    $this->postJson($url.'/logout', [], $headers)->assertOk();
    $this->postJson($url.'/login', ['phone' => '081234567890', 'pin' => '123456'], $headers)->assertUnprocessable();
    $this->postJson($url.'/login', ['phone' => '081234567890', 'pin' => '654321'], $headers)->assertOk();
    $code = basename($this->postJson('/api/v1/loyalty/'.$branch.'/customers/'.$id.'/pin-activation', [], $headers)->assertOk()->json('url'));
    $this->travel(16)->minutes();
    $this->postJson('/api/v1/customer-access/'.$code, ['pin' => '111111', 'pin_confirmation' => '111111'], $headers)->assertGone();
    $this->assertDatabaseCount('customers', 1);
});

test('item portions allocate discount and tax exactly and reject overassigned portions', function () {
    $f = selfFixture($this);
    extract($f);
    selfShift($this, $f);
    DB::table('merchants')->where('id', $branch)->update(['tax_enabled' => true, 'tax_rate_bps' => 1100]);
    $promotion = $this->postJson('/api/v1/promotions/'.$branch.'/discounts', ['name' => 'Hemat', 'type' => 'fixed', 'value' => '1', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$product]], $headers)->assertCreated()->json('id');
    DB::table('sales_promotions')->where('id', $promotion)->update(['rules_version' => 1]);
    $body = selfBody($f, ['items' => [['product_id' => $product, 'quantity' => 3, 'addon_ids' => []]], 'discount_id' => $promotion, 'expected_total_minor' => 33189, 'method' => 'transfer', 'paid' => false]);
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', $body, $headers)->assertCreated()->json('id');
    $line = DB::table('sales_order_lines')->where('order_id', $id)->value('id');
    $parts = [['label' => 'Satu', 'items' => [['line_id' => $line, 'quantity' => 1]]], ['label' => 'Dua', 'items' => [['line_id' => $line, 'quantity' => 2]]]];
    $o = $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/split', ['request_id' => str_repeat('a', 32), 'mode' => 'items', 'parts' => $parts], $headers)->assertOk()->json();
    expect(array_sum(array_column($o['parts'], 'amount_minor')))->toBe(33189);
    $parts[1]['items'][0]['quantity'] = 3;
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/split', ['request_id' => str_repeat('b', 32), 'mode' => 'items', 'parts' => $parts], $headers)->assertUnprocessable();
    $this->assertDatabaseCount('order_payment_parts', 2);
});

test('a table permits independent public orders while part links cannot reveal owner account or other payment links', function () {
    $f = selfFixture($this);
    extract($f);
    $table = DB::table('dining_tables')->insertGetId(['merchant_id' => $branch, 'name' => 'Meja 01', 'capacity' => 4, 'created_at' => now(), 'updated_at' => now()]);
    $body = selfBody($f, ['fulfillment' => 'dine_in', 'table_id' => $table]);
    $first = $this->postJson('/api/v1/menu/'.$token.'/checkout', $body, $headers)->assertCreated()->json();
    $second = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f, ['fulfillment' => 'dine_in', 'table_id' => $table]), $headers)->assertCreated()->json();
    expect($first['id'])->not->toBe($second['id']);
    $this->assertDatabaseCount('stock_reservations', 2);
    $o = $this->postJson('/api/v1/self-order/'.basename($first['tracking_url']).'/split', ['request_id' => str_repeat('a', 32), 'mode' => 'amount', 'parts' => [['label' => 'A', 'amount_minor' => 5000], ['label' => 'B', 'amount_minor' => 5000]]], $headers)->assertOk()->json();
    $this->getJson('/api/v1/pay-part/'.$o['parts'][0]['token'], $headers)->assertOk()->assertJsonCount(1, 'parts')->assertJsonPath('customer_name', null)->assertJsonPath('customer_id', null)->assertJsonPath('tracking_url', null)->assertJsonPath('bill_url', null);
    $this->postJson('/api/v1/menu-links/'.$branch.'/universal', [], $headers)->assertOk();
    $this->postJson('/api/v1/menu-links/'.$branch.'/universal', [], $headers)->assertOk();
    expect(DB::table('public_menu_links')->where('merchant_id', $branch)->where('default_slot', 1)->count())->toBe(1);
});

test('public zero total requires cashier confirmation without fake cash or points', function () {
    $f = selfFixture($this);
    extract($f);
    selfShift($this, $f);
    DB::table('products')->where('id', $product)->update(['selling_price' => 0]);
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f, ['expected_total_minor' => 0]), $headers)->assertCreated()->json();
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$o['id'].'/parts/'.$o['parts'][0]['id'].'/pay', ['request_id' => str_repeat('a', 32), 'method' => 'qris_static', 'approve' => true], $headers)->assertOk()->assertJsonPath('payment_status', 'paid');
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->assertDatabaseCount('loyalty_entries', 0);
    $this->assertDatabaseCount('stock_reservations', 0);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.stock_units', 90000);
});

test('public stock holds block POS overselling and points credit the owner exactly once at final payment', function () {
    $f = selfFixture($this);
    extract($f);
    selfShift($this, $f);
    $this->postJson('/api/v1/customer/'.$token.'/register', ['name' => 'Rina', 'phone' => '081234567890', 'pin' => '123456', 'pin_confirmation' => '123456'], $headers)->assertCreated();
    $this->putJson('/api/v1/loyalty/'.$branch.'/settings', ['enabled' => true, 'mode' => 'fixed', 'points' => 3, 'step' => '10000', 'minimum' => '0'], $headers)->assertOk();
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f, ['items' => [['product_id' => $product, 'quantity' => 9, 'addon_ids' => []]], 'expected_total_minor' => 90000]), $headers)->assertCreated()->json();
    $this->postJson('/api/v1/pos/'.$branch.'/checkout', [...selfBody($f), 'items' => [['product_id' => $product, 'quantity' => 2, 'addon_ids' => []]], 'expected_total_minor' => 20000, 'method' => 'transfer', 'paid' => true], $headers)->assertUnprocessable();
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->getJson('/api/v1/customer/'.$token.'/orders', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $o['id']);
    // Cashier-created split uses the same final settlement service with customer ownership.
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', [...selfBody($f), 'customer_id' => DB::table('customers')->value('id'), 'method' => 'transfer', 'paid' => false], $headers)->assertCreated()->json('id');
    $split = $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/split', ['request_id' => str_repeat('a', 32), 'mode' => 'amount', 'parts' => [['label' => 'A', 'amount_minor' => 5000], ['label' => 'B', 'amount_minor' => 5000]]], $headers)->assertOk()->json();
    foreach ($split['parts'] as $i => $p) {
        $body = ['request_id' => str_repeat((string) ($i + 1), 32), 'method' => 'transfer'];
        $url = '/api/v1/pos/'.$branch.'/orders/'.$id.'/parts/'.$p['id'].'/pay';
        $this->postJson($url, $body, $headers)->assertOk();
        $this->postJson($url, $body, $headers)->assertOk();
        if (! $i) {
            $this->assertDatabaseCount('loyalty_entries', 0);
        }
    }
    expect((int) DB::table('loyalty_accounts')->value('balance'))->toBe(3);
    $this->assertDatabaseCount('loyalty_entries', 1);
});

test('public reward redemption with sufficient points returns a fresh wallet and is idempotent', function () {
    $f = selfFixture($this);
    extract($f);
    $base = '/api/v1/customer/'.$token;
    $loyalty = '/api/v1/loyalty/'.$branch;
    $customer = $this->postJson($base.'/register', ['name' => 'Mira', 'phone' => '081234567890', 'pin' => '123456', 'pin_confirmation' => '123456'], $headers)->assertCreated()->json('customer.id');
    $this->putJson($loyalty.'/settings', ['enabled' => true, 'mode' => 'fixed', 'points' => 1, 'step' => '10000', 'minimum' => '0'], $headers)->assertOk();
    $this->postJson($loyalty.'/customers/'.$customer.'/adjustments', ['delta' => 10, 'reason' => 'Fixture penukaran', 'request_id' => str_repeat('a', 32)], $headers)->assertOk();
    $reward = $this->postJson('/api/v1/promotions/'.$branch.'/vouchers', ['issuance_mode' => 'points', 'name' => 'Hadiah Mira', 'type' => 'fixed', 'value' => '10', 'point_cost' => 5, 'valid_days' => 30, 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$product]], $headers)->assertCreated()->json('id');
    $body = ['promotion_id' => $reward, 'request_id' => str_repeat('b', 32)];
    $voucher = $this->postJson($base.'/redeem', $body, $headers)->assertOk()->json('id');
    $this->postJson($base.'/redeem', $body, $headers)->assertOk()->assertJsonPath('id', $voucher);
    $this->getJson($base.'/wallet', $headers)->assertOk()->assertJsonPath('balance', 5)->assertJsonCount(1, 'vouchers')->assertJsonPath('rule.enabled', true);
    $this->getJson('/api/v1/operations/'.$branch.'/customers', $headers)->assertOk()->assertJsonPath('data.0.loyalty_balance', 5);
    $this->putJson($loyalty.'/settings', ['enabled' => false, 'mode' => 'fixed', 'points' => 1, 'step' => '10000', 'minimum' => '0'], $headers)->assertOk();
    $this->postJson($base.'/redeem', ['promotion_id' => $reward, 'request_id' => str_repeat('c', 32)], $headers)->assertUnprocessable();
    $this->getJson($base.'/wallet', $headers)->assertOk()->assertJsonPath('balance', 5)->assertJsonPath('rule.enabled', false);
});

test('QRIS preparation reports missing configuration and succeeds after the branch uploads QR', function () {
    Storage::fake('local');
    $f = selfFixture($this);
    extract($f);
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated()->json();
    $url = '/api/v1/pay-part/'.$o['parts'][0]['token'];
    $body = ['request_id' => str_repeat('a', 32), 'expected_amount_minor' => 10000];
    $this->postJson($url.'/begin', $body, $headers)->assertUnprocessable();
    $this->post('/api/v1/merchant-profile/'.$branch.'/payment-qr', ['qr' => UploadedFile::fake()->image('qr.png', 256, 256)], $headers)->assertOk();
    $this->postJson($url.'/begin', $body, $headers)->assertOk()->assertJsonPath('parts.0.has_qr', true);
    $this->get($url.'/qr', $headers)->assertOk();
    $this->assertDatabaseCount('cashflow_entries', 0);
});

test('catalog page size fills three and two column grids with twelve default products', function () {
    $f = selfFixture($this);
    extract($f);
    $category = DB::table('products')->where('id', $product)->value('category_id');
    for ($i = 2; $i <= 13; $i++) {
        $this->postJson('/api/v1/catalog/'.$branch.'/products', ['name' => 'Menu '.$i, 'sku' => 'GRID-'.$i, 'category_id' => $category, 'selling_price' => '10', 'type' => 'retail', 'opening_stock' => 5, 'is_active' => true], $headers)->assertCreated();
    }
    $this->getJson('/api/v1/menu/'.$token, $headers)->assertOk()->assertJsonPath('products.per_page', 12)->assertJsonCount(12, 'products.data')->assertJsonPath('products.last_page', 2);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.per_page', 12)->assertJsonCount(12, 'products.data');
    $this->getJson('/api/v1/menu/'.$token.'?page=2', $headers)->assertOk()->assertJsonCount(1, 'products.data');
});

test('tracking and quoting do not consume the next customer checkout allowance', function () {
    $f = selfFixture($this);
    extract($f);
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated()->json();
    for ($i = 0; $i < 15; $i++) {
        $this->getJson('/api/v1/self-order/'.basename($o['tracking_url']), $headers)->assertOk();
        $this->postJson('/api/v1/menu/'.$token.'/quote', ['items' => selfBody($f)['items']], $headers)->assertOk();
    }
    $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated();
    $this->assertDatabaseCount('sales_orders', 2);
});

test('AI waiter is branch scoped and filters invented products without leaking provider errors', function () {
    $f = selfFixture($this);
    extract($f);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.model' => 'qwen4-max', 'ai.base_url' => 'https://synthetic.example/compatible-mode/v1']);
    Http::fake(['*' => Http::sequence()->push(['choices' => [['message' => ['content' => json_encode(['reply' => 'Coba Kopi Susu.', 'product_ids' => [$product, 999999]])]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 8]])->push(['error' => 'secret-provider-detail'], 403)]);
    $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Saya ingin kopi.'], $headers)->assertOk()->assertJsonPath('products.0.id', $product)->assertJsonPath('products.0.thumbnail_url', '/api/v1/menu/'.$token.'/photos/'.$product)->assertJsonCount(1, 'products');
    $this->assertDatabaseHas('ai_calls', ['merchant_id' => $branch, 'status' => 'success', 'model' => 'qwen4-max']);
    Http::assertSent(fn ($r) => $r['model'] === 'qwen4-max' && str_contains($r['messages'][0]['content'], 'Kopi Susu'));

    $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Kopi?'], $headers)->assertStatus(503)->assertDontSee('secret-provider-detail');
    config(['ai.api_key' => '']);
    $this->getJson('/api/v1/menu/'.$token.'/ai')->assertOk()->assertJsonPath('configured', false)->assertDontSee('synthetic-key');
});

test('AI quota is reserved once and translations use branch cache', function () {
    $f = selfFixture($this);
    extract($f);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.base_url' => 'https://synthetic.example/v1', 'ai.daily_limit' => 1]);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode([$product.'.name' => 'Milk Coffee'])]]]])]);
    $url = '/api/v1/menu/'.$token.'/ai/translations';
    $body = ['product_ids' => [$product], 'locale' => 'en'];
    $this->postJson($url, $body, $headers)->assertOk()->assertJsonPath('translations', [$product.'.name' => 'Milk Coffee']);
    $this->postJson($url, $body, $headers)->assertOk();
    Http::assertSentCount(1);
    $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Kopi'], $headers)->assertStatus(429);
});

test('account history wizard and receipt require the current customer ownership', function () {
    $f = selfFixture($this);
    extract($f);
    $base = '/api/v1/customer/'.$token;
    $this->postJson($base.'/register', ['name' => 'Rina', 'phone' => '081234567890', 'pin' => '123456', 'pin_confirmation' => '123456'], $headers)->assertCreated();
    $order = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated()->json();
    $this->getJson($base.'/orders', $headers)->assertOk()->assertJsonPath('data.0.tracking_url', url('/customer-order/'.$token.'/'.$order['id']));
    $this->getJson($base.'/orders/'.$order['id'], $headers)->assertOk()->assertJsonPath('customer_authenticated', true);
    DB::table('sales_orders')->where('id', $order['id'])->update(['origin' => 'pos', 'public_ciphertext' => null]);
    $this->getJson($base.'/orders/'.$order['id'], $headers)->assertOk()->assertJsonPath('origin', 'pos')->assertJsonPath('tracking_url', null);
    $this->postJson($base.'/logout', [], $headers)->assertOk();
    $this->getJson($base.'/orders/'.$order['id'], $headers)->assertUnauthorized();
    $this->postJson($base.'/register', ['name' => 'Budi', 'phone' => '081234567891', 'pin' => '654321', 'pin_confirmation' => '654321'], $headers)->assertCreated();
    $this->getJson($base.'/orders/'.$order['id'], $headers)->assertNotFound();
    $this->get('/customer-receipt/'.$token.'/'.$order['id'], $headers)->assertNotFound();
});

test('AI waiter receives language switching instructions independently of interface locale', function () {
    $f = selfFixture($this);
    extract($f);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.base_url' => 'https://synthetic.example/v1']);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['reply' => 'A coffee recommendation.', 'product_ids' => []])]]]])]);
    $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Could you recommend a coffee?', 'locale' => 'id', 'history' => [['role' => 'user', 'content' => 'Saya ingin kopi.']]], $headers)->assertOk();
    Http::assertSent(function ($r) {
        $system = $r['messages'][0]['content'];

        return str_contains($system, 'pesan pengguna TERAKHIR') && str_contains($system, 'pertanyaan bahasa Indonesia, jawab bahasa Indonesia') && str_contains($system, 'pertanyaan bahasa Inggris, jawab bahasa Inggris') && $r['messages'][2]['content'] === 'Could you recommend a coffee?';
    });
});

test('AI waiter uses full product descriptions and restricts attractive explanations to recorded facts', function () {
    $f = selfFixture($this);
    extract($f);
    $description = str_repeat('Kopi dengan karakter lembut. ', 20).'Catatan khusus: aroma karamel dari profil sangrai, tanpa sirup karamel.';
    DB::table('products')->where('id', $product)->update(['description' => $description]);
    config(['ai.enabled' => true, 'ai.api_key' => 'synthetic-key', 'ai.base_url' => 'https://synthetic.example/v1']);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['reply' => 'Kopi berkarakter lembut.', 'product_ids' => [$product]])]]]])]);
    $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Jelaskan kopinya.'], $headers)->assertOk();
    Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'tanpa sirup karamel') && str_contains($r['messages'][0]['content'], 'Deskripsi produk dalam katalog adalah acuan utama') && str_contains($r['messages'][0]['content'], 'tanpa menambah fakta baru') && str_contains($r['messages'][0]['content'], 'Jangan memakai pengetahuan umum tentang nama hidangan sebagai fakta resep'));
});

test('refund permission remains distinct from cancellation on repeated refunded orders', function () {
    $f = selfFixture($this);
    extract($f);
    $o = $this->postJson('/api/v1/menu/'.$token.'/checkout', selfBody($f), $headers)->assertCreated()->json();
    $role = $this->postJson('/api/v1/merchant-roles', ['name' => 'Refund only', 'permissions' => ['orders.refund']], $headers)->assertCreated()->json('id');
    $id = $this->postJson('/api/v1/staff-accounts', ['name' => 'Refund operator', 'email' => 'refund.operator@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role], $headers)->assertCreated()->json('id');
    $this->actingAs(User::find($id));
    $url = '/api/v1/pos/'.$branch.'/orders/'.$o['id'].'/reverse';
    $this->postJson($url, [], $headers)->assertForbidden();
    DB::table('sales_orders')->where('id', $o['id'])->update(['payment_status' => 'refunded']);
    $this->postJson($url, [], $headers)->assertUnprocessable();
});

test('customer packaging automatically follows product and variant configuration while cashier keeps choosing', function () {
    extract(selfFixture($this));
    $ops = '/api/v1/operations/'.$branch;
    $catalog = '/api/v1/catalog/'.$branch;
    $cups = [];
    foreach (['S', 'M'] as $size) {
        $cups[$size] = $this->postJson($ops.'/packaging', ['name' => 'Cup '.$size, 'unit' => 'pcs', 'selling_price' => '2', 'product_ids' => $size === 'S' ? [$product] : []], $headers)->assertCreated()->json('id');
        $this->postJson($ops.'/inventory/'.$cups[$size].'/movements', ['request_id' => bin2hex(random_bytes(16)), 'direction' => 'in', 'quantity' => '10', 'note' => 'Fixture kemasan'], $headers)->assertCreated();
    }
    $url = '/api/v1/menu/'.$token;
    $this->postJson($url.'/quote', ['items' => [['product_id' => $product, 'quantity' => 1, 'addon_ids' => []]]], $headers)->assertOk()->assertJsonPath('lines.0.packaging_item_id', $cups['S']);
    $pack = fn ($id) => ['inventory_item_id' => $id, 'quantity' => '1', 'use_master_price' => true, 'price_included' => true];
    $saved = $this->postJson($catalog.'/products', ['name' => 'Ukuran otomatis', 'sku' => 'AUTO-PACK', 'category_id' => DB::table('products')->where('id', $product)->value('category_id'), 'selling_price' => '100', 'type' => 'retail', 'is_active' => true, 'has_variants' => true,
        'configuration' => ['packaging' => [$pack($cups['S'])], 'variants' => [
            ['name' => 'S', 'sku' => 'AUTO-S', 'is_active' => true, 'opening_stock' => 5, 'custom_configuration' => false],
            ['name' => 'M', 'sku' => 'AUTO-M', 'is_active' => true, 'opening_stock' => 5, 'custom_configuration' => true, 'selling_price' => '200', 'packaging' => [$pack($cups['M'])]],
        ]]], $headers)->assertCreated()->json();
    $variants = collect($saved['configuration']['variants'])->keyBy('name');
    foreach (['S', 'M'] as $size) {
        $item = ['product_id' => $saved['id'], 'variant_id' => $variants[$size]['id'], 'quantity' => 1, 'addon_ids' => []];
        // A stale or tampered client choice cannot override the configured customer packaging.
        $quote = $this->postJson($url.'/quote', ['items' => [[...$item, 'packaging_id' => 999999]]], $headers)->assertOk()->assertJsonPath('lines.0.packaging_item_id', $cups[$size])->json();
        $order = $this->postJson($url.'/checkout', ['request_id' => bin2hex(random_bytes(16)), 'customer_name' => 'Fixture kemasan', 'fulfillment' => 'takeaway', 'items' => [$item], 'expected_total_minor' => $quote['total_minor']], $headers)->assertCreated()->json('id');
        $this->assertDatabaseHas('sales_order_lines', ['order_id' => $order, 'packaging_item_id' => $cups[$size]]);
    }
    $this->postJson('/api/v1/pos/'.$branch.'/quote', ['items' => [['product_id' => $saved['id'], 'variant_id' => $variants['M']['id'], 'quantity' => 1, 'addon_ids' => []]]], $headers)->assertUnprocessable();
});
