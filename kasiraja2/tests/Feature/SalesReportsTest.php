<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Jakarta'));
    $this->seed(KasirAjaDemoSeeder::class);
    $this->reportOwner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->reportMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->reportHeaders = ['Origin' => 'http://localhost'];
    $this->actingAs($this->reportOwner)->withSession(['merchant_id' => $this->reportMerchant]);
    $this->reportUrl = '/api/v1/insights/'.$this->reportMerchant;
    $catalog = '/api/v1/catalog/'.$this->reportMerchant;
    $category = $this->postJson($catalog.'/categories', ['name' => 'Laporan', 'parent_id' => null, 'sort_order' => 0, 'archived' => false], $this->reportHeaders)->assertCreated()->json('id');
    $product = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Produk laporan', 'sku' => 'REPORT-01', 'category_id' => $category,
        'selling_price' => '100.05', 'type' => 'retail', 'opening_stock' => 1000, 'is_active' => true], $this->reportHeaders)->assertCreated()->json('id');
    $this->postJson('/api/v1/cash/'.$this->reportMerchant.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'Uji', 'opening_amount' => '0'], $this->reportHeaders)->assertCreated();
    $promotion = $this->postJson('/api/v1/promotions/'.$this->reportMerchant.'/discounts', ['name' => '10%', 'type' => 'percentage', 'value' => '10', 'min_purchase' => '0', 'is_active' => true, 'product_scope' => 'selected', 'product_ids' => [$product]], $this->reportHeaders)->assertCreated()->json('id');
    $this->reportOrder = $this->postJson('/api/v1/pos/'.$this->reportMerchant.'/checkout', ['request_id' => str_repeat('b', 32),
        'items' => [['product_id' => $product, 'variant_id' => null, 'addon_ids' => [], 'quantity' => 1]],
        'method' => 'transfer', 'paid' => true, 'discount_id' => $promotion, 'expected_total_minor' => 9005], $this->reportHeaders)->assertCreated()->json('id');
});

test('dashboard and reports use local payment dates and do not double count POS cashflow', function () {
    $this->getJson($this->reportUrl.'/reports?start=2026-11-30&end=2026-12-01', $this->reportHeaders)->assertOk()
        ->assertJsonPath('daily.0.sales_minor', 0)->assertJsonPath('daily.1.sales_minor', 9005)
        ->assertJsonPath('totals.subtotal_minor', 10005)->assertJsonPath('totals.discount_minor', 1000)
        ->assertJsonPath('totals.income_minor', 9005)->assertJsonPath('totals.paid_count', 1)
        ->assertJsonPath('methods.transfer.sales_minor', 9005);
    $this->getJson($this->reportUrl.'/dashboard', $this->reportHeaders)->assertOk()
        ->assertJsonPath('today.sales_minor', 9005)->assertJsonPath('today.net_cashflow_minor', 9005)->assertJsonPath('active_shifts', 1);
    $this->getJson($this->reportUrl.'/reports?start=2026-12-01&end=2026-12-01&format=csv', $this->reportHeaders)
        ->assertOk()->assertDownload('laporan-2026-12-01-2026-12-01.csv')->assertStreamedContent("\xEF\xBB\xBFTanggal,Pembayaran,Subtotal,Potongan,\"Penjualan sebelum pajak\",Modal,\"Refund sebelum pajak\",\"Penjualan bersih\",\"Pajak penjualan\",\"Pembayaran diterima\",\"Kasflow masuk\",\"Kasflow keluar\"\n2026-12-01,1,100.05,10.00,90.05,0.00,0.00,90.05,0.00,90.05,90.05,0.00\n");
});

test('later refunds appear on their own day without rewriting earlier payments', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'Asia/Jakarta'));
    $this->postJson('/api/v1/pos/'.$this->reportMerchant.'/orders/'.$this->reportOrder.'/reverse', ['request_id' => str_repeat('c', 32), 'reason' => 'Refund hari berikutnya'], $this->reportHeaders)->assertOk();
    $this->getJson($this->reportUrl.'/reports?start=2026-12-01&end=2026-12-02', $this->reportHeaders)->assertOk()
        ->assertJsonPath('daily.0.net_sales_minor', 9005)->assertJsonPath('daily.1.net_sales_minor', -9005)
        ->assertJsonPath('totals.net_sales_minor', 0)->assertJsonPath('totals.net_cashflow_minor', 0)
        ->assertJsonPath('methods.transfer.refund_minor', 9005);
});

test('report date bounds and verified branch permissions apply to screen and export', function () {
    $this->getJson($this->reportUrl.'/reports?start=2026-12-02&end=2026-12-01', $this->reportHeaders)->assertUnprocessable();
    $this->getJson($this->reportUrl.'/reports?start=2026-01-01&end=2026-12-01', $this->reportHeaders)->assertUnprocessable();
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/insights/'.$other.'/reports?format=csv', $this->reportHeaders)->assertNotFound();
    $staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->actingAs($staff)->getJson($this->reportUrl.'/reports', $this->reportHeaders)->assertForbidden();
    $this->getJson($this->reportUrl.'/reports?format=csv', $this->reportHeaders)->assertForbidden();
    $this->getJson($this->reportUrl.'/dashboard', $this->reportHeaders)->assertOk();
});

test('voided manual expenses disappear from reports while active expenses remain', function () {
    $url = '/api/v1/cash/'.$this->reportMerchant.'/entries';
    $body = ['request_id' => str_repeat('e', 32), 'title' => 'Tes pengeluaran', 'direction' => 'out', 'method' => 'cash', 'category' => 'other', 'amount' => '15000', 'occurred_at' => '2026-12-01T10:00'];
    $id = $this->postJson($url, $body, $this->reportHeaders)->assertCreated()->json('id');
    $this->getJson($this->reportUrl.'/reports', $this->reportHeaders)->assertOk()->assertJsonPath('totals.expense_minor', 1500000);
    $this->postJson($url.'/'.$id.'/void', ['request_id' => str_repeat('f', 32), 'reason' => 'Dibatalkan'], $this->reportHeaders)->assertOk();
    $this->getJson($this->reportUrl.'/reports', $this->reportHeaders)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('totals.expense_minor', 0)->assertJsonPath('totals.net_cashflow_minor', 9005);
    $this->assertDatabaseHas('cashflow_entries', ['id' => $id, 'void_reason' => 'Dibatalkan']);
});

test('tax details use paid snapshots and signed refund dates before pagination', function () {
    DB::table('sales_orders')->where('id', $this->reportOrder)->update(['tax_minor' => 900, 'tax_rate_bps' => 1000, 'total_minor' => 9905, 'status' => 'preparing']);
    $this->getJson($this->reportUrl.'/taxes?start=2026-12-01&end=2026-12-01', $this->reportHeaders)->assertOk()->assertJsonPath('total_minor', 900)->assertJsonPath('records.data.0.event', 'paid')->assertJsonPath('records.data.0.basis_minor', 9005)->assertJsonPath('records.data.0.tax_rate_bps', 1000);
    DB::table('merchants')->where('id', $this->reportMerchant)->update(['tax_rate_bps' => 2000]);
    DB::table('sales_orders')->where('id', $this->reportOrder)->update(['payment_status' => 'refunded', 'reversed_at' => '2026-12-02 02:00:00']);
    $this->getJson($this->reportUrl.'/taxes?start=2026-12-02&end=2026-12-02', $this->reportHeaders)->assertOk()->assertJsonPath('total_minor', -900)->assertJsonPath('records.data.0.event', 'refunded')->assertJsonPath('records.data.0.tax_minor', -900)->assertJsonPath('records.data.0.tax_rate_bps', 1000);
    $this->getJson($this->reportUrl.'/taxes?start=2026-12-01&end=2026-12-02', $this->reportHeaders)->assertOk()->assertJsonPath('total_minor', 0)->assertJsonPath('records.total', 2);
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->getJson('/api/v1/insights/'.$other.'/taxes?start=2026-12-01&end=2026-12-02', $this->reportHeaders)->assertNotFound();
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail())->getJson($this->reportUrl.'/taxes?start=2026-12-01&end=2026-12-02', $this->reportHeaders)->assertForbidden();
});
