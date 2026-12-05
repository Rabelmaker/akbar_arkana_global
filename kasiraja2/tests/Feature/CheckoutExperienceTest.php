<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaLoyaltyCheckoutSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function experienceFixture($test): array
{
    $test->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $test->actingAs($owner)->withSession(['merchant_id' => $branch]);
    $headers = ['Origin' => 'http://localhost'];
    $category = $test->postJson('/api/v1/catalog/'.$branch.'/categories', ['name' => 'Minuman', 'parent_id' => null], $headers)->assertCreated()->json('id');
    $child = $test->postJson('/api/v1/catalog/'.$branch.'/categories', ['name' => 'Kopi', 'parent_id' => $category], $headers)->assertCreated()->json('id');
    $product = $test->postJson('/api/v1/catalog/'.$branch.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Kopi <script>alert(1)</script>', 'sku' => 'CHECKOUT-01', 'category_id' => $category, 'subcategory_id' => $child, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 100, 'is_active' => true, 'is_featured' => true, 'is_specialty' => true], $headers)->assertCreated()->json('id');
    $test->postJson('/api/v1/cash/'.$branch.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Checkout', 'opening_amount' => '10000'], $headers)->assertCreated();

    return compact('owner', 'branch', 'headers', 'category', 'child', 'product');
}
function experienceSale(array $f, array $extra = []): array
{
    return ['request_id' => bin2hex(random_bytes(16)), 'items' => [['product_id' => $f['product'], 'quantity' => 1, 'addon_ids' => []]], 'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 10000, ...$extra];
}

test('tax follows promotion with half-up rounding and points exclude tax', function () {
    $f = experienceFixture($this);
    extract($f);
    $this->putJson('/api/v1/checkout-settings/'.$branch, ['tax_enabled' => true, 'tax_rate' => '11', 'receipt_width' => 80, 'qris_mode' => 'manual'], $headers)->assertOk();
    $customer = $this->postJson('/api/v1/loyalty/'.$branch.'/customers', ['name' => 'Rina', 'phone' => '081234567890', 'request_id' => str_repeat('b', 32)], $headers)->assertOk()->json('customer.id');
    $this->putJson('/api/v1/loyalty/'.$branch.'/settings', ['enabled' => true, 'mode' => 'amount', 'points' => 1, 'step' => '110', 'minimum' => '0'], $headers)->assertOk();
    $quote = $this->postJson('/api/v1/pos/'.$branch.'/quote', ['items' => experienceSale($f)['items']], $headers)->assertOk()->assertJsonPath('tax_minor', 1100)->assertJsonPath('total_minor', 11100);
    $order = $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f, ['expected_total_minor' => 11100, 'customer_id' => $customer]), $headers)->assertCreated()->assertJsonPath('points_earned', 0)->json('id');
    $this->assertDatabaseHas('cashflow_entries', ['order_id' => $order, 'amount_minor' => 11100]);
    $discount = $this->postJson('/api/v1/promotions/'.$branch.'/discounts', ['name' => 'Potong sepuluh', 'type' => 'percentage', 'value' => '10', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$product]], $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/pos/'.$branch.'/quote', ['items' => experienceSale($f)['items'], 'discount_id' => $discount], $headers)->assertOk()->assertJsonPath('tax_minor', 990)->assertJsonPath('total_minor', 9990);
    DB::table('products')->where('id', $product)->update(['selling_price' => '0.50']);
    $this->postJson('/api/v1/pos/'.$branch.'/quote', ['items' => experienceSale($f)['items'], 'promotion_mode' => 'none'], $headers)->assertOk()->assertJsonPath('tax_minor', 6)->assertJsonPath('total_minor', 56);
});

test('pending payment preserves tax and bill identity and reports separate collected money', function () {
    $f = experienceFixture($this);
    extract($f);
    DB::table('merchants')->where('id', $branch)->update(['tax_enabled' => true, 'name' => 'Nama lama']);
    $body = experienceSale($f, ['paid' => false, 'expected_total_minor' => 11100]);
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', $body, $headers)->assertCreated()->json('id');
    $this->get('/bills/'.$branch.'/'.$id)->assertNotFound();
    DB::table('merchants')->where('id', $branch)->update(['name' => 'Nama baru', 'tax_rate_bps' => 5000]);
    $pay = ['request_id' => str_repeat('c', 32), 'method' => 'cash', 'received_amount' => '120'];
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/pay', $pay, $headers)->assertOk()->assertJsonPath('total_minor', 11100)->assertJsonPath('change_minor', 900);
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/pay', $pay, $headers)->assertOk();
    $this->get('/bills/'.$branch.'/'.$id.'?width=58')->assertOk()->assertSee('Nama lama')->assertDontSee('Nama baru')->assertSee('Kopi &lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)->assertSee('58mm', false);
    $report = $this->getJson('/api/v1/insights/'.$branch.'/dashboard', $headers)->assertOk()->assertJsonPath('today.sales_minor', 11100)->assertJsonPath('today.tax_minor', 1100)->assertJsonPath('today.collected_minor', 11100)->assertJsonPath('today.income_minor', 11100);
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/reverse', ['request_id' => str_repeat('d', 32), 'reason' => 'Refund'], $headers)->assertOk();
    $this->getJson('/api/v1/insights/'.$branch.'/dashboard', $headers)->assertOk()->assertJsonPath('today.tax_refund_minor', 1100)->assertJsonPath('today.net_sales_minor', 0)->assertJsonPath('today.net_cashflow_minor', 0);
    $this->assertDatabaseCount('cashflow_entries', 2);
});

test('catalog tabs scope subcategories and share manual and automatic tags on public menu', function () {
    $f = experienceFixture($this);
    extract($f);
    $menu = $this->postJson('/api/v1/menu-links/'.$branch, ['label' => 'Menu'], $headers)->assertCreated()->json('url');
    $token = basename($menu);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog?category_id='.$category.'&subcategory_id='.$child, $headers)->assertOk()->assertJsonPath('products.data.0.tags', ['Unggulan', 'Specialty']);
    $body = experienceSale($f);
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', $body, $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/pos/'.$branch.'/checkout', $body, $headers)->assertOk();
    $this->getJson('/api/v1/menu/'.$token.'?category_id='.$category.'&subcategory_id='.$child)->assertOk()->assertJsonPath('products.data.0.tags', ['Unggulan', 'Specialty', 'Top Selling'])->assertJsonPath('categories.1.parent_id', $category);
    $this->getJson('/api/v1/menu/'.$token.'?subcategory_id='.$child)->assertUnprocessable();
    $this->postJson('/api/v1/pos/'.$branch.'/orders/'.$id.'/reverse', ['request_id' => str_repeat('d', 32), 'reason' => 'Refund'], $headers)->assertOk();
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.tags', ['Unggulan', 'Specialty']);
    $this->postJson('/api/v1/catalog/'.$branch.'/products', ['configuration' => noPackagingFixture(), 'is_top_selling' => true], $headers)->assertUnprocessable()->assertJsonValidationErrors('is_top_selling');
});

test('QRIS proof requires accepted order then cashier verification and is idempotent', function () {
    Storage::fake('local');
    $f = experienceFixture($this);
    extract($f);
    $this->post('/api/v1/merchant-profile/'.$branch.'/payment-qr', ['qr' => UploadedFile::fake()->image('qr.png', 256, 256)], $headers)->assertOk();
    $menu = $this->postJson('/api/v1/menu-links/'.$branch, ['label' => 'Menu'], $headers)->assertCreated()->json('url');
    $request = $this->postJson('/api/v1/menu/'.basename($menu).'/orders', ['customer_name' => 'Nadia', 'request_id' => str_repeat('b', 32), 'expected_total_minor' => 10000, 'items' => experienceSale($f)['items']], $headers)->assertCreated()->json();
    $token = basename($request['tracking_url']);
    $url = '/api/v1/customer-order-status/'.$token;
    $begin = ['request_id' => str_repeat('c', 32), 'expected_total_minor' => 10000];
    $this->postJson($url.'/qris', $begin, $headers)->assertNotFound();
    $order = $this->postJson('/api/v1/customer-orders/'.$branch.'/'.$request['id'].'/accept', ['expected_total_minor' => 10000], $headers)->assertOk()->json('order_id');
    $this->postJson($url.'/qris', [...$begin, 'expected_total_minor' => 1], $headers)->assertConflict();
    $this->postJson($url.'/qris', $begin, $headers)->assertOk()->assertJsonPath('status', 'awaiting_proof');
    $this->postJson($url.'/qris', $begin, $headers)->assertOk();
    $this->get($url.'/qr')->assertOk();
    $file = UploadedFile::fake()->image('proof.png', 300, 400);
    $upload = ['request_id' => str_repeat('d', 32), 'proof' => $file];
    $this->post($url.'/proof', $upload, $headers)->assertOk()->assertJsonPath('status', 'review');
    $this->post($url.'/proof', $upload, $headers)->assertOk();
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->assertDatabaseHas('sales_orders', ['id' => $order, 'payment_status' => 'pending']);
    $this->get('/api/v1/pos/'.$branch.'/orders/'.$order.'/proof', $headers)->assertOk();
    $review = '/api/v1/pos/'.$branch.'/orders/'.$order.'/proof-review';
    $this->postJson($review, ['request_id' => str_repeat('e', 32), 'approve' => false], $headers)->assertUnprocessable();
    $this->postJson($review, ['request_id' => str_repeat('e', 32), 'approve' => false, 'reason' => 'Bukti tidak terbaca'], $headers)->assertOk()->assertJsonPath('status', 'rejected');
    $this->postJson($url.'/qris', [...$begin, 'request_id' => str_repeat('f', 32)], $headers)->assertOk();
    $this->post($url.'/proof', ['request_id' => str_repeat('9', 32), 'proof' => UploadedFile::fake()->image('proof2.png', 300, 400)], $headers)->assertOk();
    $confirm = ['request_id' => str_repeat('8', 32), 'approve' => true];
    $this->postJson($review, $confirm, $headers)->assertOk()->assertJsonPath('status', 'paid');
    $this->postJson($review, $confirm, $headers)->assertOk();
    $this->postJson($review, [...$confirm, 'approve' => false, 'reason' => 'Keputusan diubah'], $headers)->assertConflict();
    $this->getJson($url)->assertOk()->assertJsonPath('payment_status', 'paid')->assertJsonPath('bill_url', '/customer-bill/'.$token);
    $this->get('/customer-bill/'.$token)->assertOk();
    $this->assertDatabaseCount('cashflow_entries', 1);
    $this->get($url.'/qr')->assertNotFound();
    $this->get('/customer-bill/'.str_repeat('0', 64))->assertNotFound();
});

test('checkout settings QRIS and bills respect branch role boundaries and validate uploads', function () {
    Storage::fake('local');
    $f = experienceFixture($this);
    extract($f);
    $settings = '/api/v1/checkout-settings/'.$branch;
    $this->putJson($settings, ['tax_enabled' => true, 'tax_rate' => '11', 'receipt_width' => 80, 'qris_mode' => 'gateway'], $headers)->assertUnprocessable();
    $this->putJson($settings, ['tax_enabled' => true, 'tax_rate' => '100.01', 'receipt_width' => 79, 'qris_mode' => 'manual'], $headers)->assertUnprocessable();
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/checkout-settings/'.$other, $headers)->assertNotFound();
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f), $headers)->assertCreated()->json('id');
    $this->get('/bills/'.$other.'/'.$id)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->withSession(['merchant_id' => $branch]);
    $this->getJson($settings, $headers)->assertForbidden();
    $this->get('/bills/'.$branch.'/'.$id)->assertOk();
    $this->post('/api/v1/customer-order-status/'.str_repeat('0', 64).'/proof', ['request_id' => str_repeat('c', 32), 'proof' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')], $headers)->assertUnprocessable();
});

test('loyalty checkout fixtures preserve transactions points and owner edits on rerun', function () {
    Storage::fake('local');
    $this->seed(KasirAjaLoyaltyCheckoutSeeder::class);
    $owner = User::where('email', 'loyalty@kasiraja.test')->firstOrFail();
    $branch = $owner->assigned_merchant_id;
    $counts = [];
    foreach (['sales_orders', 'loyalty_entries', 'loyalty_vouchers', 'inventory_movements'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    DB::table('merchants')->where('id', $branch)->update(['tax_rate_bps' => 500]);
    DB::table('loyalty_accounts')->where('merchant_id', $branch)->where('balance', '>', 0)->decrement('balance');
    $balances = DB::table('loyalty_accounts')->pluck('balance', 'id')->all();
    $this->seed(KasirAjaLoyaltyCheckoutSeeder::class);
    foreach ($counts as $table => $count) {
        expect(DB::table($table)->count())->toBe($count);
    }
    expect(DB::table('loyalty_accounts')->pluck('balance', 'id')->all())->toBe($balances);
    $this->assertDatabaseHas('merchants', ['id' => $branch, 'tax_rate_bps' => 500]);
    expect(DB::table('loyalty_accounts')->where('merchant_id', $branch)->min('balance'))->toBeLessThan(0);
});

test('top selling counts distinct paid orders rather than units or repeated lines and expires after thirty days', function () {
    $f = experienceFixture($this);
    extract($f);
    $ids = [$product];
    foreach (range(1, 5) as $n) {
        $ids[] = $this->postJson('/api/v1/catalog/'.$branch.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Menu '.$n, 'sku' => 'RANK-'.$n, 'category_id' => $category, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 200, 'is_active' => true], $headers)->assertCreated()->json('id');
    }
    $original = experienceSale($f);
    $original['items'][] = $original['items'][0];
    $original['expected_total_minor'] = 20000;
    $first = $this->postJson('/api/v1/pos/'.$branch.'/checkout', $original, $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/pos/'.$branch.'/checkout', $original, $headers)->assertOk();
    $second = $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f), $headers)->assertCreated()->json('id');
    foreach (array_slice($ids, 1) as $index => $id) {
        $qty = $index === 0 ? 99 : 1;
        $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f, ['items' => [['product_id' => $id, 'quantity' => $qty, 'addon_ids' => []]], 'expected_total_minor' => 10000 * $qty]), $headers)->assertCreated();
    }
    $catalog = $this->getJson('/api/v1/pos/'.$branch.'/catalog?per_page=100', $headers)->assertOk()->json('products.data');
    $tagged = collect($catalog)->filter(fn ($row) => in_array('Top Selling', $row['tags']))->pluck('id')->sort()->values()->all();
    expect($tagged)->toBe(array_slice($ids, 0, 5));
    DB::table('sales_orders')->whereIn('id', [$first, $second])->update(['paid_at' => now('UTC')->subDays(31)]);
    $catalog = $this->getJson('/api/v1/pos/'.$branch.'/catalog?per_page=100', $headers)->assertOk()->json('products.data');
    expect(collect($catalog)->firstWhere('id', $product)['tags'])->not->toContain('Top Selling');
    expect(collect($catalog)->firstWhere('id', $ids[5])['tags'])->toContain('Top Selling');
});

test('free checkout has zero tax no cash entry and no earned points', function () {
    $f = experienceFixture($this);
    extract($f);
    DB::table('merchants')->where('id', $branch)->update(['tax_enabled' => true]);
    $discount = $this->postJson('/api/v1/promotions/'.$branch.'/discounts', ['name' => 'Gratis', 'type' => 'percentage', 'value' => '100', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$product]], $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f, ['expected_total_minor' => 0, 'discount_id' => $discount, 'method' => 'cash']), $headers)->assertCreated()->assertJsonPath('total_minor', 0)->assertJsonPath('tax_minor', 0)->assertJsonPath('payment_status', 'paid')->assertJsonPath('points_earned', 0);
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->getJson('/api/v1/pos/'.$branch.'/catalog', $headers)->assertOk()->assertJsonPath('products.data.0.tags', ['Unggulan', 'Specialty']);
});

test('receipt keeps its immutable private logo after branch logo replacement and masks customer phone', function () {
    Storage::fake('local');
    $f = experienceFixture($this);
    extract($f);
    $profile = $this->post('/api/v1/merchant-profile/'.$branch.'/logo', ['logo' => UploadedFile::fake()->image('first.png', 100, 80)], $headers)->assertOk()->json();
    $customer = $this->postJson('/api/v1/loyalty/'.$branch.'/customers', ['name' => 'Rina', 'phone' => '081234567890', 'request_id' => str_repeat('b', 32)], $headers)->assertOk()->json('customer.id');
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f, ['customer_id' => $customer]), $headers)->assertCreated()->json('id');
    $snapshot = json_decode(DB::table('sales_orders')->where('id', $id)->value('bill_snapshot'), true);
    $logo = Storage::disk('local')->get($snapshot['logo']);
    $this->post('/api/v1/merchant-profile/'.$branch.'/logo', ['logo' => UploadedFile::fake()->image('second.png', 180, 180)], $headers)->assertOk();
    $this->get('/bills/'.$branch.'/'.$id)->assertOk()->assertSee('data:image/png;base64,'.base64_encode($logo), false)->assertSee('••••7890')->assertDontSee('081234567890');
    $this->get('/bills/'.$branch.'/'.$id)->assertOk();
    $this->assertDatabaseCount('cashflow_entries', 1);
    expect(Storage::disk('local')->get($snapshot['logo']))->toBe($logo);
});

test('public stale tax response returns the new rate so customer can reconfirm without reloading', function () {
    $f = experienceFixture($this);
    extract($f);
    $menu = $this->postJson('/api/v1/menu-links/'.$branch, ['label' => 'Menu'], $headers)->assertCreated()->json('url');
    DB::table('merchants')->where('id', $branch)->update(['tax_enabled' => true, 'tax_rate_bps' => 1200]);
    $body = ['customer_name' => 'Nadia', 'request_id' => str_repeat('b', 32), 'expected_total_minor' => 11100, 'items' => experienceSale($f)['items']];
    $this->postJson('/api/v1/menu/'.basename($menu).'/orders', $body, $headers)->assertConflict()->assertJsonPath('total_minor', 11200)->assertJsonPath('tax_minor', 1200)->assertJsonPath('tax_rate_bps', 1200);
    $this->postJson('/api/v1/menu/'.basename($menu).'/orders', [...$body, 'expected_total_minor' => 11200], $headers)->assertCreated();
    $this->assertDatabaseCount('customer_order_requests', 1);
});

test('table creation publishes QR once and deletion revokes menu while retaining table history', function () {
    $f = experienceFixture($this);
    extract($f);
    $url = '/api/v1/operations/'.$branch.'/tables';
    $id = $this->postJson($url, ['name' => 'Meja teras', 'capacity' => 4], $headers)->assertCreated()->json('id');
    $this->postJson('/api/v1/table-menus/'.$branch, [], $headers)->assertOk();
    $this->postJson('/api/v1/table-menus/'.$branch, [], $headers)->assertOk();
    expect(DB::table('public_menu_links')->where('table_id', $id)->whereNull('revoked_at')->count())->toBe(1);
    $row = $this->getJson($url.'?search=Meja%20teras', $headers)->assertOk()->json('data.0');
    expect($row['qr_url'])->not->toBeEmpty();
    $token = basename($row['url']);
    $this->getJson('/api/v1/menu/'.$token, $headers)->assertOk()->assertJsonPath('locked_table_id', $id);
    $this->deleteJson($url.'/'.$id, [], $headers)->assertNoContent();
    $this->getJson($url.'?search=Meja%20teras', $headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/menu/'.$token, $headers)->assertNotFound();
    $this->assertDatabaseHas('dining_tables', ['id' => $id]);
    $this->deleteJson('/api/v1/operations/999999/tables/'.$id, [], $headers)->assertNotFound();
});

test('disabled loyalty hides points on receipts without deleting earned history', function () {
    $f = experienceFixture($this);
    extract($f);
    $customer = $this->postJson('/api/v1/loyalty/'.$branch.'/customers', ['name' => 'Rina', 'phone' => '081234567890', 'request_id' => str_repeat('c', 32)], $headers)->assertOk()->json('customer.id');
    $this->putJson('/api/v1/loyalty/'.$branch.'/settings', ['enabled' => true, 'mode' => 'fixed', 'points' => 1, 'step' => '10000', 'minimum' => '0'], $headers)->assertOk();
    $id = $this->postJson('/api/v1/pos/'.$branch.'/checkout', experienceSale($f, ['customer_id' => $customer]), $headers)->assertCreated()->json('id');
    $this->get('/bills/'.$branch.'/'.$id)->assertOk()->assertSee('Poin transaksi');
    $this->putJson('/api/v1/loyalty/'.$branch.'/settings', ['enabled' => false, 'mode' => 'fixed', 'points' => 1, 'step' => '10000', 'minimum' => '0'], $headers)->assertOk();
    $this->getJson('/api/v1/pos/'.$branch.'/lookups', $headers)->assertOk()->assertJsonPath('loyalty_enabled', false);
    $this->get('/bills/'.$branch.'/'.$id)->assertOk()->assertDontSee('Poin');
    expect((int) DB::table('loyalty_accounts')->where('customer_id', $customer)->value('balance'))->toBe(1);
});
