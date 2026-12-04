<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->cashOwner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->cashStaff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->cashMerchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->cashBranch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->cashHeaders = ['Origin' => 'http://localhost'];
    $this->cashUrl = "/api/v1/cash/{$this->cashMerchant}";
    $this->actingAs($this->cashOwner)->withSession(['merchant_id' => $this->cashMerchant]);
});

function cashEntryFixture(array $changes = []): array
{
    return [...[
        'request_id' => str_repeat('b', 32), 'title' => 'Pemasukan sintetis',
        'direction' => 'in', 'method' => 'cash', 'category' => 'other',
        'amount' => '25000.01', 'occurred_at' => '2026-12-01T10:00', 'shift_id' => null,
    ], ...$changes];
}

test('a cashier has one active shift per branch and closed summaries are immutable', function () {
    $open = ['request_id' => str_repeat('a', 32), 'name' => 'Pagi', 'opening_amount' => '100000.01'];
    $shift = $this->postJson($this->cashUrl.'/shifts', $open, $this->cashHeaders)
        ->assertCreated()->assertJsonPath('summary.expected_cash_minor', 10000001)->json('id');
    $this->postJson($this->cashUrl.'/shifts', $open, $this->cashHeaders)->assertOk()->assertJsonPath('id', $shift);
    $this->postJson($this->cashUrl.'/shifts', [...$open, 'request_id' => str_repeat('c', 32)], $this->cashHeaders)->assertConflict();
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(['shift_id' => $shift]), $this->cashHeaders)->assertCreated();
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture([
        'request_id' => str_repeat('c', 32), 'shift_id' => $shift,
        'direction' => 'out', 'category' => 'utility', 'amount' => '5000.02',
    ]), $this->cashHeaders)->assertCreated();
    $transfer = $this->postJson($this->cashUrl.'/entries', cashEntryFixture([
        'request_id' => str_repeat('d', 32), 'shift_id' => $shift, 'method' => 'transfer', 'amount' => '30000',
    ]), $this->cashHeaders)->assertCreated()->json('id');
    $this->getJson($this->cashUrl.'/shifts/'.$shift, $this->cashHeaders)
        ->assertOk()->assertJsonPath('summary.expected_cash_minor', 12000000)
        ->assertJsonPath('summary.income_minor', 5500001);
    $close = ['request_id' => str_repeat('e', 32), 'actual_amount' => '119000', 'notes' => 'Selisih hitung uji'];
    $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', $close, $this->cashHeaders)
        ->assertOk()->assertJsonPath('difference_minor', -100000);
    $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', $close, $this->cashHeaders)->assertOk();
    $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', [...$close, 'actual_amount' => '120000'], $this->cashHeaders)->assertConflict();
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(['request_id' => str_repeat('f', 32), 'shift_id' => $shift]), $this->cashHeaders)->assertConflict();
    $this->postJson($this->cashUrl.'/entries/'.$transfer.'/void', ['request_id' => str_repeat('f', 32), 'reason' => 'Uji'], $this->cashHeaders)->assertConflict();
    $this->getJson($this->cashUrl.'/shifts', $this->cashHeaders)->assertOk()->assertJsonPath('current', null)
        ->assertJsonPath('history.data.0.summary.expected_cash_minor', 12000000);
});

test('cashflow corrections preserve the original and reject unsafe or repeated mutations', function () {
    $shift = $this->postJson($this->cashUrl.'/shifts', [
        'request_id' => str_repeat('a', 32), 'name' => 'Uji', 'opening_amount' => '0',
    ], $this->cashHeaders)->assertCreated()->json('id');
    $payload = cashEntryFixture(['shift_id' => $shift, 'amount' => '1.01']);
    $entry = $this->postJson($this->cashUrl.'/entries', $payload, $this->cashHeaders)->assertCreated()->json('id');
    $this->cashOwner->forceFill(['name' => 'Admin Uji Baru'])->save();
    $this->postJson($this->cashUrl.'/entries', $payload, $this->cashHeaders)->assertOk()->assertJsonPath('id', $entry);
    $this->postJson($this->cashUrl.'/entries', [...$payload, 'amount' => '2'], $this->cashHeaders)->assertConflict();
    $correction = [...$payload, 'request_id' => str_repeat('c', 32), 'amount' => '2.02', 'reason' => 'Nominal dikoreksi'];
    $replacement = $this->putJson($this->cashUrl.'/entries/'.$entry, $correction, $this->cashHeaders)
        ->assertCreated()->assertJsonPath('replaces_id', $entry)->json('id');
    $this->putJson($this->cashUrl.'/entries/'.$entry, $correction, $this->cashHeaders)->assertOk()->assertJsonPath('id', $replacement);
    $this->assertDatabaseHas('cashflow_entries', ['id' => $entry, 'amount_minor' => 101, 'void_reason' => 'Nominal dikoreksi']);
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture([
        'request_id' => str_repeat('d', 32), 'shift_id' => $shift, 'direction' => 'out', 'amount' => '3',
    ]), $this->cashHeaders)->assertUnprocessable();
    $this->assertDatabaseCount('cashflow_entries', 2);
    $void = ['request_id' => str_repeat('e', 32), 'reason' => 'Catatan batal'];
    $this->postJson($this->cashUrl.'/entries/'.$replacement.'/void', $void, $this->cashHeaders)->assertOk();
    $this->postJson($this->cashUrl.'/entries/'.$replacement.'/void', $void, $this->cashHeaders)->assertOk();
    $this->getJson($this->cashUrl.'/entries?date=2026-12-01', $this->cashHeaders)
        ->assertOk()->assertJsonPath('totals.income_minor', 0)->assertJsonPath('entries.total', 2);
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(['amount' => '0']), $this->cashHeaders)->assertUnprocessable();
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(['amount' => '1.001']), $this->cashHeaders)->assertUnprocessable();
});

test('shift rollover is atomic and closing remains available after subscription expiry', function () {
    $shift = $this->postJson($this->cashUrl.'/shifts', [
        'request_id' => str_repeat('a', 32), 'name' => 'Pagi', 'opening_amount' => '100',
    ], $this->cashHeaders)->assertCreated()->json('id');
    $close = [
        'request_id' => str_repeat('b', 32), 'actual_amount' => '100',
        'next_shift' => ['name' => 'Siang', 'opening_amount' => '50'],
    ];
    $next = $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', $close, $this->cashHeaders)
        ->assertOk()->json('next_shift_id');
    $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', $close, $this->cashHeaders)->assertOk()->assertJsonPath('next_shift_id', $next);
    $this->assertDatabaseCount('cashier_shifts', 2);
    DB::table('tenant_subscriptions')->update(['status' => 'expired']);
    $this->postJson($this->cashUrl.'/shifts/'.$next.'/close', [...$close, 'request_id' => str_repeat('c', 32)], $this->cashHeaders)->assertForbidden();
    $this->assertDatabaseHas('cashier_shifts', ['id' => $next, 'closed_at' => null]);
    $this->postJson($this->cashUrl.'/shifts/'.$next.'/close', [
        'request_id' => str_repeat('d', 32), 'actual_amount' => '50',
    ], $this->cashHeaders)->assertOk()->assertJsonPath('difference_minor', 0);
});

test('cash desk enforces branch membership, role permissions and cashier ownership', function () {
    $shift = $this->postJson($this->cashUrl.'/shifts', [
        'request_id' => str_repeat('a', 32), 'name' => 'Admin', 'opening_amount' => '0',
    ], $this->cashHeaders)->assertCreated()->json('id');
    $this->actingAs($this->cashStaff)->withSession(['merchant_id' => $this->cashMerchant]);
    $this->getJson($this->cashUrl.'/shifts', $this->cashHeaders)->assertOk()->assertJsonCount(0, 'history.data');
    $this->getJson($this->cashUrl.'/shifts/'.$shift, $this->cashHeaders)->assertForbidden();
    $this->postJson($this->cashUrl.'/shifts/'.$shift.'/close', [
        'request_id' => str_repeat('b', 32), 'actual_amount' => '0',
    ], $this->cashHeaders)->assertForbidden();
    $this->getJson($this->cashUrl.'/entries', $this->cashHeaders)->assertForbidden();
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(), $this->cashHeaders)->assertForbidden();
    $this->postJson($this->cashUrl.'/shifts', [
        'request_id' => str_repeat('b', 32), 'name' => 'Staff', 'opening_amount' => '0',
    ], $this->cashHeaders)->assertCreated();
    $this->actingAs($this->cashOwner)->withSession(['merchant_id' => $this->cashBranch]);
    $this->getJson($this->cashUrl.'/shifts', $this->cashHeaders)->assertOk();
    $this->getJson("/api/v1/cash/{$this->cashBranch}/shifts/{$shift}", $this->cashHeaders)->assertNotFound();
    $this->actingAs(branchAdminFixture($this->cashBranch));
    $this->postJson("/api/v1/cash/{$this->cashBranch}/entries", cashEntryFixture(['shift_id' => $shift]), $this->cashHeaders)
        ->assertUnprocessable()->assertJsonValidationErrors('shift_id');
});

test('daily cashflow dates follow the branch timezone', function () {
    DB::table('merchants')->where('id', $this->cashMerchant)->update(['timezone' => 'Asia/Makassar']);
    $this->postJson($this->cashUrl.'/entries', cashEntryFixture(['occurred_at' => '2026-12-01T00:15']), $this->cashHeaders)->assertCreated();
    $this->assertDatabaseHas('cashflow_entries', ['occurred_at' => '2026-11-30 16:15:00']);
    $this->getJson($this->cashUrl.'/entries?date=2026-11-30', $this->cashHeaders)->assertOk()->assertJsonCount(0, 'entries.data');
    $this->getJson($this->cashUrl.'/entries?date=2026-12-01', $this->cashHeaders)
        ->assertOk()->assertJsonPath('totals.income_minor', 2500001);
});

test('cash desk endpoints require authentication', function () {
    $this->app['auth']->guard('web')->logout();
    $this->getJson($this->cashUrl.'/shifts', $this->cashHeaders)->assertUnauthorized();
    $this->getJson($this->cashUrl.'/entries', $this->cashHeaders)->assertUnauthorized();
    $this->postJson($this->cashUrl.'/shifts', [], $this->cashHeaders)->assertUnauthorized();
});
