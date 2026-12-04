<?php

use App\Domains\Operations\CashLedger;
use App\Domains\Operations\SaleCatalog;
use App\Domains\Operations\SalePromotions;
use App\Domains\Operations\SplitPayments;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaProductPromotionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->shop = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->other = (int) DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->headers = ['Origin' => 'http://localhost'];
    $this->actingAs($this->owner)->withSession(['merchant_id' => $this->shop]);
    $base = '/api/v1/catalog/'.$this->shop;
    $cat = $this->postJson($base.'/categories', ['name' => 'Fixture pengalaman', 'parent_id' => null], $this->headers)->assertCreated()->json('id');
    $this->products = [];
    foreach (['A', 'B'] as $name) {
        $this->products[] = $this->postJson($base.'/products', ['name' => 'Menu '.$name, 'sku' => 'EXPERIENCE-'.$name, 'category_id' => $cat, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 100, 'is_active' => true], $this->headers)->assertCreated()->json('id');
    }
    $this->postJson('/api/v1/cash/'.$this->shop.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Pengalaman', 'opening_amount' => '1000'], $this->headers)->assertCreated();
});
function experiencePromotion($test, int $product, array $extra = []): int
{
    return $test->postJson('/api/v1/promotions/'.$test->shop.'/'.($extra['kind'] ?? 'discounts'), ['name' => 'Promo '.bin2hex(random_bytes(3)), 'type' => 'percentage', 'value' => '10', 'min_purchase' => '0', 'product_scope' => 'selected', 'product_ids' => [$product], 'is_active' => true, ...$extra], $test->headers)->assertCreated()->json('id');
}
function experienceOrderBody($test, array $extra = []): array
{
    return ['request_id' => bin2hex(random_bytes(16)), 'items' => array_map(fn ($id) => ['product_id' => $id, 'quantity' => 2, 'addon_ids' => []], $test->products), 'method' => 'transfer', 'paid' => true, 'expected_total_minor' => 36000, ...$extra];
}
test('automatic product discounts choose the best per product and voucher replaces all discounts', function () {
    $first = experiencePromotion($this, $this->products[0]);
    experiencePromotion($this, $this->products[0], ['value' => '5']);
    $second = experiencePromotion($this, $this->products[1]);
    $body = experienceOrderBody($this);
    $url = '/api/v1/pos/'.$this->shop;
    $this->postJson($url.'/quote', $body, $this->headers)->assertOk()->assertJsonPath('discount_minor', 4000)->assertJsonCount(2, 'applied_promotions');
    $id = $this->postJson($url.'/checkout', $body, $this->headers)->assertCreated()->json('id');
    $this->postJson($url.'/checkout', $body, $this->headers)->assertOk();
    $this->assertDatabaseCount('sales_order_promotions', 2);
    $this->assertDatabaseHas('sales_promotions', ['id' => $first, 'used_count' => 1]);
    $this->assertDatabaseHas('sales_promotions', ['id' => $second, 'used_count' => 1]);
    experiencePromotion($this, $this->products[0], ['kind' => 'vouchers', 'code' => 'TESTONLY', 'type' => 'fixed', 'value' => '30']);
    $this->postJson($url.'/quote', [...$body, 'voucher_code' => 'TESTONLY'], $this->headers)->assertOk()->assertJsonPath('discount_minor', 6000)->assertJsonCount(1, 'applied_promotions');
    $this->postJson($url.'/quote', [...$body, 'voucher_code' => 'TESTONLY', 'discount_id' => $first], $this->headers)->assertUnprocessable();
});
test('new promotion base excludes extras and allocates a cap exactly across quantities', function () {
    $id = experiencePromotion($this, $this->products[0], ['type' => 'fixed', 'value' => '20', 'max_discount' => '25']);
    $result = app(SalePromotions::class)->calculate($this->shop, 60000, [], [['product_id' => $this->products[0], 'product_unit_minor' => 10000, 'quantity' => 3, 'total_minor' => 60000]]);
    expect($result['discount_minor'])->toBe(2500)->and($result['applied_promotions'][0]['allocations'][0]['discount_minor'])->toBe(2500);
    $this->postJson('/api/v1/promotions/'.$this->shop.'/discounts', ['name' => 'Tidak valid', 'type' => 'fixed', 'value' => '1', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => $this->products], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('product_ids');
    DB::table('sales_promotions')->where('id', $id)->update(['rules_version' => 1, 'product_scope' => 'all', 'product_ids' => null]);
    expect(app(SalePromotions::class)->calculate($this->shop, 60000, [])['discount_minor'])->toBe(0);
    expect(app(SalePromotions::class)->calculate($this->shop, 60000, ['discount_id' => $id])['discount_minor'])->toBe(2000);
});
test('paid digital receipts are downloadable and protected by store access', function () {
    $url = '/api/v1/pos/'.$this->shop;
    $body = experienceOrderBody($this, ['expected_total_minor' => 40000]);
    $order = $this->postJson($url.'/checkout', $body, $this->headers)->assertCreated()->json('id');
    $png = $this->get('/bills/'.$this->shop.'/'.$order.'?format=png&download=1')->assertOk()->assertHeader('Content-Type', 'image/png');
    expect(substr($png->getContent(), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
    expect(getimagesizefromstring($png->getContent())[0])->toBe(800);
    $pdf = $this->get('/bills/'.$this->shop.'/'.$order.'?format=pdf&download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');
    $this->get('/bills/'.$this->other.'/'.$order.'?format=pdf')->assertNotFound();
    $pending = $this->postJson($url.'/checkout', experienceOrderBody($this, ['expected_total_minor' => 40000, 'paid' => false]), $this->headers)->assertCreated()->json('id');
    $this->get('/bills/'.$this->shop.'/'.$pending.'?format=png')->assertNotFound();
});
test('shift sales exclude manual cash movements and separate refunds', function () {
    $this->postJson('/api/v1/pos/'.$this->shop.'/checkout', experienceOrderBody($this, ['expected_total_minor' => 40000]), $this->headers)->assertCreated();
    $shift = DB::table('cashier_shifts')->where('merchant_id', $this->shop)->first();
    $summary = app(CashLedger::class)->summary($shift);
    expect($summary['sales']['income_minor'])->toBe(40000)->and($summary['sales']['methods']['transfer']['in_minor'])->toBe(40000)->and($summary['expected_cash_minor'])->toBe(100000);
});
test('notifications and guide progress are isolated and guide does not fabricate completion', function () {
    $url = '/api/v1/order-notifications/'.$this->shop;
    $this->getJson($url, $this->headers)->assertOk()->assertJsonPath('unread', 0);
    $order = $this->postJson('/api/v1/pos/'.$this->shop.'/checkout', experienceOrderBody($this, ['expected_total_minor' => 40000]), $this->headers)->assertCreated()->json('id');
    app(SplitPayments::class)->event($order, 'awaiting_verification', 'Bukti sintetis');
    $cursor = $this->getJson($url, $this->headers)->assertOk()->assertJsonPath('unread', 1)->json('cursor');
    $this->postJson($url.'/read', ['cursor' => $cursor], $this->headers)->assertNoContent();
    $this->getJson($url, $this->headers)->assertJsonPath('unread', 0);
    $this->getJson('/api/v1/order-notifications/'.$this->other, $this->headers)->assertNotFound();
    $guide = '/api/v1/store-guide/'.$this->shop;
    $this->putJson($guide, ['dismissed' => true, 'skipped' => ['tables']], $this->headers)->assertOk()->assertJsonPath('dismissed', true)->assertJsonPath('skipped.0', 'tables')->assertJsonPath('steps.10.done', false);
    $this->putJson($guide, ['dismissed' => false, 'skipped' => ['not-a-step']], $this->headers)->assertUnprocessable();
    $staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->actingAs($staff)->getJson($guide, $this->headers)->assertForbidden();
});

test('guest checkout receives automatic product discounts and notification once on idempotent retry', function () {
    foreach ($this->products as $product) {
        experiencePromotion($this, $product);
    }
    $menu = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Fixture diskon mandiri'], $this->headers)->assertCreated()->json('url');
    $url = '/api/v1/menu/'.basename($menu);
    $body = [...experienceOrderBody($this), 'customer_name' => 'Tamu sintetis', 'fulfillment' => 'takeaway'];
    $this->postJson($url.'/quote', $body, $this->headers)->assertOk()->assertJsonPath('total_minor', 36000)->assertJsonCount(2, 'applied_promotions');
    $order = $this->postJson($url.'/checkout', $body, $this->headers)->assertCreated()->json('id');
    $this->postJson($url.'/checkout', $body, $this->headers)->assertOk()->assertJsonPath('id', $order);
    $this->getJson('/api/v1/order-notifications/'.$this->shop, $this->headers)->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('records.0.order_id', $order);
    $lineIds = DB::table('sales_order_lines')->where('order_id', $order)->orderBy('id')->pluck('id');
    $parts = [['label' => 'Produk A', 'items' => [['line_id' => $lineIds[0], 'quantity' => 2]]], ['label' => 'Produk B', 'items' => [['line_id' => $lineIds[1], 'quantity' => 2]]]];
    $split = $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$order.'/split', ['request_id' => str_repeat('c', 32), 'mode' => 'items', 'parts' => $parts], $this->headers)->assertOk();
    $split->assertJsonPath('parts.0.amount_minor', 18000)->assertJsonPath('parts.1.amount_minor', 18000);
});
test('promotion samples are repeatable and never activate on a real owner account', function () {
    DB::table('users')->where('id', $this->owner->id)->update(['is_demo_account' => false]);
    $this->seed(KasirAjaProductPromotionsSeeder::class);
    expect(DB::table('sales_promotions')->where('merchant_id', $this->shop)->count())->toBe(0);
    DB::table('users')->where('id', $this->owner->id)->update(['is_demo_account' => true]);
    $this->seed(KasirAjaProductPromotionsSeeder::class);
    $this->seed(KasirAjaProductPromotionsSeeder::class);
    expect(DB::table('sales_promotions')->where('merchant_id', $this->shop)->count())->toBe(4);
});

test('catalog previews show crossed price only when one unit meets automatic discount rules', function () {
    $product = $this->products[0];
    experiencePromotion($this, $product, ['value' => '10']);
    experiencePromotion($this, $this->products[1], ['min_purchase' => '200']);
    $items = $this->getJson('/api/v1/pos/'.$this->shop.'/catalog', $this->headers)->assertOk()->json('products.data');
    $a = collect($items)->firstWhere('id', $product);
    $b = collect($items)->firstWhere('id', $this->products[1]);
    expect($a['original_price_minor'])->toBe(10000)->and($a['sale_price_minor'])->toBe(9000)->and($a['saving_minor'])->toBe(1000)->and($b['saving_minor'])->toBe(0)->and($b['promotion_conditions'][0]['minimum_minor'])->toBe(20000);
});
test('variant photo is optional private and available through scoped public gallery', function () {
    Storage::fake('local');
    $product = $this->products[0];
    $tenant = DB::table('merchants')->where('id', $this->shop)->value('tenant_id');
    $variant = DB::table('product_variants')->insertGetId(['tenant_id' => $tenant, 'product_id' => $product, 'name' => 'Dingin', 'name_key' => 'dingin', 'sku' => 'GALLERY-COLD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $url = '/api/v1/catalog/'.$this->shop.'/products/'.$product.'/variants/'.$variant.'/photo';
    $this->post($url, ['photo' => UploadedFile::fake()->image('cold.png', 400, 400)], $this->headers)->assertOk()->assertJsonStructure(['photo_url']);
    $key = DB::table('product_variants')->where('id', $variant)->value('photo_key');
    $this->get('/api/v1/product-gallery/'.$this->shop.'/'.$product.'/media/'.$key.'/large')->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->post('/api/v1/catalog/'.$this->shop.'/products/'.$product.'/photo', ['photo' => UploadedFile::fake()->image('main.jpg', 400, 400)], $this->headers)->assertOk();
    $menu = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Foto fixture'], $this->headers)->assertCreated()->json('url');
    $gallery = '/api/v1/menu/'.basename($menu).'/gallery/'.$product;
    $photos = $this->getJson($gallery)->assertOk()->assertJsonCount(2, 'photos')->json('photos');
    $this->get($photos[1]['url'])->assertOk();
    $this->get($gallery.'/media/'.Str::uuid().'/large')->assertNotFound();
    $this->getJson('/api/v1/product-gallery/'.$this->other.'/'.$product, $this->headers)->assertNotFound();
    $this->deleteJson($url, [], $this->headers)->assertOk()->assertJsonPath('photo_url', null);
    $this->getJson($gallery)->assertJsonCount(1, 'photos');
    $this->post($url, ['photo' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')], $this->headers)->assertUnprocessable();
});
test('opening a detail marks only existing notifications of that order read', function () {
    $a = $this->postJson('/api/v1/pos/'.$this->shop.'/checkout', experienceOrderBody($this, ['expected_total_minor' => 40000]), $this->headers)->assertCreated()->json('id');
    $b = $this->postJson('/api/v1/pos/'.$this->shop.'/checkout', experienceOrderBody($this, ['expected_total_minor' => 40000]), $this->headers)->assertCreated()->json('id');
    $events = app(SplitPayments::class);
    $events->event($a, 'awaiting_verification');
    $events->event($b, 'awaiting_payment');
    $base = '/api/v1/order-notifications/'.$this->shop;
    $cursor = $this->getJson($base, $this->headers)->assertJsonPath('unread', 2)->json('cursor');
    $this->postJson($base.'/read', ['cursor' => $cursor, 'order_id' => $a], $this->headers)->assertNoContent();
    $this->getJson($base, $this->headers)->assertJsonPath('unread', 1);
    $events->event($a, 'awaiting_verification');
    $this->getJson($base, $this->headers)->assertJsonPath('unread', 2);
    $this->postJson($base.'/read', ['cursor' => $cursor, 'order_id' => 999999], $this->headers)->assertNotFound();
});

test('practice tour resumes a real step and skipping never manufactures store records', function () {
    $url = '/api/v1/store-guide/'.$this->shop;
    $before = DB::table('sales_orders')->count();
    $this->putJson($url, ['step_key' => 'catalog', 'finished' => false, 'dismissed' => false, 'skipped' => ['tables', 'addons']], $this->headers)->assertOk()->assertJsonPath('step_key', 'catalog')->assertJsonPath('finished', false);
    $this->getJson($url, $this->headers)->assertOk()->assertJsonPath('step_key', 'catalog')->assertJsonPath('version', 2)->assertJsonPath('skipped.1', 'addons');
    $this->putJson($url, ['step_key' => 'catalog', 'finished' => false, 'dismissed' => true, 'skipped' => ['tables', 'addons']], $this->headers)->assertOk()->assertJsonPath('dismissed', true);
    expect(DB::table('sales_orders')->count())->toBe($before);
    $this->getJson('/api/v1/store-guide/'.$this->other, $this->headers)->assertNotFound();
});

test('catalog display uses purchasable packaging price and leaves separate packaging outside the discount', function () {
    experiencePromotion($this, $this->products[0], ['value' => '10', 'min_purchase' => '200']);
    $card = app(SaleCatalog::class)->presentCard(['id' => $this->products[0], 'has_variants' => false, 'price_minor' => 10000, 'packaging' => [['price_minor' => 20000, 'extra_price_minor' => 5000]]], $this->shop);
    expect($card['display_original_minor'])->toBe(25000)->and($card['display_sale_minor'])->toBe(23000)->and($card['saving_minor'])->toBe(2000)->and($card['price_minor'])->toBe(10000);
});
