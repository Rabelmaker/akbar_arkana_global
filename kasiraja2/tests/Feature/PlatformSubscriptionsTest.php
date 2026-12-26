<?php

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaPlatformDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->platform = User::where('email', 'superadmin@kasiraja.test')->firstOrFail();
    $this->tenant = DB::table('tenants')->value('id');
    $this->plan = ['name' => 'Operasional Pro', 'price_minor' => 14900000, 'billing_days' => 30,
        'user_limit' => 20, 'merchant_limit' => 1, 'product_limit' => 1000,
        'trial_days' => 14, 'staff_invitations' => true, 'is_default' => false];
});

test('platform data and mutations reject guests and branch admins', function () {
    $this->getJson('/api/v1/platform/plans')->assertUnauthorized();
    $this->actingAs(User::where('email', 'admin@kasiraja.test')->firstOrFail());
    foreach (['plans', 'tenants', 'subscription-history'] as $path) {
        $this->getJson('/api/v1/platform/'.$path)->assertForbidden();
    }
    $this->postJson('/api/v1/platform/plans', $this->plan)->assertForbidden();
    $this->putJson('/api/v1/platform/plans/1', $this->plan)->assertForbidden();
    $this->postJson('/api/v1/platform/plans/1/archive')->assertForbidden();
    $this->postJson('/api/v1/platform/tenants/'.$this->tenant.'/activate')->assertForbidden();
    $this->get('/platform/plans')->assertForbidden();
});

test('plans preserve the default and existing customer entitlements with audit', function () {
    $this->actingAs($this->platform);
    $this->postJson('/api/v1/platform/plans', [])->assertUnprocessable();
    $default = DB::table('subscription_plans')->where('is_default', true)->value('id');
    $this->postJson('/api/v1/platform/plans/'.$default.'/archive')->assertConflict();
    $id = $this->postJson('/api/v1/platform/plans', $this->plan)->assertCreated()->json('id');
    $this->putJson('/api/v1/platform/plans/'.$id, [...$this->plan, 'is_default' => true])->assertOk();
    expect(DB::table('subscription_plans')->where('is_default', true)->count())->toBe(1);
    $this->assertDatabaseHas('subscription_plans', ['id' => $id, 'is_default' => true]);
    $old = (array) DB::table('subscription_plans')->find($default);
    $this->putJson('/api/v1/platform/plans/'.$default, [...$old, 'merchant_limit'=>1, 'period_unit'=>'month', 'user_limit' => 1])->assertCreated();
    $this->assertDatabaseHas('subscription_plans', ['id' => $default, 'user_limit' => $old['user_limit']]);
    $this->postJson('/api/v1/platform/plans/'.$default.'/archive')->assertOk();
    $this->assertDatabaseHas('platform_subscription_events', ['subscription_plan_id' => $default, 'kind' => 'plan_archived', 'actor_id' => $this->platform->id]);
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'subscription_plan_id' => $default]);
    $this->getJson('/api/v1/platform/tenants?search=admin%40kasiraja.test')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/platform/subscription-history')->assertOk()->assertJsonCount(4, 'data');
});

test('verified manual payments activate once and renew paid time using server prices', function () {
    $this->travelTo(now()->startOfSecond());
    $this->actingAs($this->platform);
    $id = $this->postJson('/api/v1/platform/plans', $this->plan)->assertCreated()->json('id');
    $payment = ['subscription_plan_id' => $id, 'periods' => 2, 'request_key' => str_repeat('a', 32),
        'reference' => 'TRANSFER-SINTETIS-001', 'payment_verified' => true, 'expected_price_minor' => 14900000, 'expected_billing_days' => 30];
    $url = '/api/v1/platform/tenants/'.$this->tenant.'/activate';
    $this->postJson($url, [...$payment, 'payment_verified' => false])->assertUnprocessable();
    $this->postJson($url, [...$payment, 'expected_price_minor' => 1])->assertConflict();
    $this->postJson($url, [...$payment, 'expected_billing_days' => 31])->assertConflict();
    $event = $this->postJson($url, $payment)->assertCreated()->assertJsonPath('amount_minor', 29800000)->json('id');
    $this->postJson($url, $payment)->assertOk()->assertJsonPath('id', $event);
    $day = now('Asia/Jakarta')->toDateString();
    $this->getJson("/api/v1/platform/analytics?from=$day&to=$day")
        ->assertOk()->assertJsonPath('mrr', 14900000)
        ->assertJsonPath('series.0.revenue', 29800000)->assertJsonPath('converted', 1);
    $this->postJson($url, [...$payment, 'periods' => 3])->assertConflict();
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'status' => 'active', 'ends_at' => now()->addMonthsNoOverflow(2)->toDateTimeString()]);
    $this->postJson($url, [...$payment, 'periods' => 1, 'request_key' => str_repeat('b', 32)])->assertConflict();
    $this->postJson($url, [...$payment, 'periods' => 1, 'reference' => 'TRANSFER-SINTETIS-002', 'request_key' => str_repeat('b', 32)])->assertCreated();
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'ends_at' => now()->addMonthsNoOverflow(3)->toDateTimeString()]);
    expect(DB::table('platform_subscription_events')->where('kind', 'payment_verified')->count())->toBe(2);
    // Subscription income never enters branch cashflow.
    $this->assertDatabaseCount('cashflow_entries', 0);
    $this->postJson('/api/v1/platform/plans/'.$id.'/archive')->assertOk();
    $this->postJson($url, [...$payment, 'reference' => 'TRANSFER-SINTETIS-003', 'request_key' => str_repeat('c', 32)])->assertUnprocessable();
});

test('subscription activation rejects undersized plans and nonexistent tenants', function () {
    $this->actingAs($this->platform);
    $id = $this->postJson('/api/v1/platform/plans', [...$this->plan, 'user_limit' => 1])->assertCreated()->json('id');
    $payment = ['subscription_plan_id' => $id, 'periods' => 1, 'request_key' => str_repeat('d', 32),
        'reference' => 'QA', 'payment_verified' => true, 'expected_price_minor' => 14900000, 'expected_billing_days' => 30];
    $this->postJson('/api/v1/platform/tenants/'.$this->tenant.'/activate', $payment)->assertConflict();
    $this->postJson('/api/v1/platform/tenants/999999/activate', $payment)->assertNotFound();
    expect(DB::table('platform_subscription_events')->where('kind', 'payment_verified')->exists())->toBeFalse();
});

test('renewal counts active stores and preserves archived store history', function () {
    $this->actingAs($this->platform);
    $plan = $this->postJson('/api/v1/platform/plans', $this->plan)->assertCreated()->json('id');
    $extra = DB::table('merchants')->insertGetId(['tenant_id' => $this->tenant, 'name' => 'Cabang historis sintetis', 'timezone' => 'Asia/Jakarta', 'created_at' => now(), 'updated_at' => now()]);
    $payment = ['subscription_plan_id' => $plan, 'periods' => 1, 'request_key' => str_repeat('e', 32),
        'reference' => 'RENEW-ARCHIVED-FIXTURE', 'payment_verified' => true, 'expected_price_minor' => 14900000, 'expected_billing_days' => 30];
    $url = '/api/v1/platform/tenants/'.$this->tenant.'/activate';
    $this->postJson($url, $payment)->assertConflict();
    DB::table('merchants')->where('id', $extra)->update(['archived_at' => now()]);
    $this->postJson($url, $payment)->assertCreated();
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'subscription_plan_id' => $plan, 'status' => 'active']);
    $this->assertDatabaseHas('merchants', ['id' => $extra, 'tenant_id' => $this->tenant]);
    expect(DB::table('merchants')->where('id', $extra)->value('archived_at'))->not->toBeNull();
    $this->getJson('/api/v1/platform/tenants?search=admin%40kasiraja.test')->assertOk()->assertJsonPath('data.0.branch_count', 1);
});

test('platform demo seeder preserves passwords and never promotes an existing account', function () {
    $this->seed(KasirAjaPlatformDemoSeeder::class);
    $demo = User::where('email', 'demo.platform@kasiraja.test')->firstOrFail();
    $demo->forceFill(['password' => 'Changed-by-demo-owner'])->save();
    $this->seed(KasirAjaPlatformDemoSeeder::class);
    expect(Hash::check('Changed-by-demo-owner', $demo->fresh()->password))->toBeTrue();
    expect(User::where('email', $demo->email)->count())->toBe(1);
    $demo->forceFill(['is_platform_admin' => false])->save();
    expect(fn () => $this->seed(KasirAjaPlatformDemoSeeder::class))->toThrow(RuntimeException::class);
    expect($demo->fresh()->is_platform_admin)->toBeFalse();
});

test('subscription reports respect local dates exclude demo by default and export matching totals', function () {
    $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
    $plan = DB::table('subscription_plans')->value('id');
    $owner = User::factory()->create(['is_demo_account' => false]);
    $tenant = DB::table('tenants')->insertGetId(['owner_id' => $owner->id, 'name' => 'Tenant sintetis laporan', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('tenant_subscriptions')->insert(['tenant_id' => $tenant, 'subscription_plan_id' => $plan, 'status' => 'active', 'ends_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$tenant, '2026-11-30 17:00:00', 1000000, 'payment_verified'],
        [$this->tenant, '2026-12-01 16:59:59', 2000000, 'payment_verified'],
        [$this->tenant, '2026-11-30 16:59:59', 9000000, 'payment_verified'],
        [$this->tenant, '2026-12-01 17:00:00', 9000000, 'payment_verified'],
        [$tenant, '2026-12-01 12:00:00', 9000000, 'plan_saved']] as [$target, $time, $amount, $kind]) {
        DB::table('platform_subscription_events')->insert(['tenant_id' => $target, 'subscription_plan_id' => $plan, 'actor_id' => $this->platform->id, 'actor_name' => 'QA', 'kind' => $kind, 'amount_minor' => $amount, 'after_snapshot' => '{}', 'created_at' => $time]);
    }
    $url = '/api/v1/platform/subscription-report?start=2026-12-01&end=2026-12-01';
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs($owner)->getJson($url)->assertForbidden();
    $this->actingAs($this->platform)->getJson($url)->assertOk()->assertJsonPath('timezone', 'Asia/Jakarta')
        ->assertJsonPath('include_demo', false)->assertJsonPath('totals.amount_minor', 1000000)
        ->assertJsonPath('totals.payments', 1)->assertJsonPath('totals.paying_tenants', 1)->assertJsonPath('current.active_tenants', 1);
    $this->getJson($url.'&include_demo=1')->assertOk()->assertJsonPath('include_demo', false)->assertJsonPath('totals.amount_minor', 1000000)
        ->assertJsonPath('totals.payments', 1)->assertJsonPath('totals.paying_tenants', 1)->assertJsonPath('daily.0.amount_minor', 1000000);
    $forcedCsv = $this->get($url.'&include_demo=1&format=csv')->assertOk()->streamedContent();
    expect($forcedCsv)->toContain('2026-12-01,1,10000.00')->not->toContain('30000.00');
    $csv = $this->get($url.'&format=csv')->assertOk()->assertDownload('langganan-2026-12-01-2026-12-01.csv')->streamedContent();
    expect($csv)->toContain('2026-12-01,1,10000.00')->not->toContain('30000.00');
});

test('subscription reports reject invalid dates and allow long windows', function () {
    $this->actingAs($this->platform);
    $this->getJson('/api/v1/platform/subscription-report?start=2026-01-01&end=2026-12-31')->assertOk()->assertJsonCount(365,'daily');
    foreach (['start=2026-12-02&end=2026-12-01', 'start=not-a-date', 'include_demo=wrong'] as $query) {
        $this->getJson('/api/v1/platform/subscription-report?'.$query)->assertUnprocessable();
    }
});

function reversalPayment($test, string $key = 'a', int $price = 14900000): int
{
    $plan = $test->postJson('/api/v1/platform/plans', [...$test->plan, 'price_minor' => $price])->assertCreated()->json('id');

    return $test->postJson('/api/v1/platform/tenants/'.$test->tenant.'/activate', ['subscription_plan_id' => $plan, 'periods' => 1, 'request_key' => str_repeat($key, 32), 'reference' => 'SUB-'.$key, 'payment_verified' => true, 'expected_price_minor' => $price, 'expected_billing_days' => 30])->assertCreated()->json('id');
}

function reversalPayload(string $key = 'c'): array
{
    return ['request_key' => str_repeat($key, 32), 'reference' => 'REFUND-'.$key, 'reason' => 'Koreksi sintetis', 'confirmed' => true];
}

test('subscription reversal restores the previous subscription once and preserves gross income', function () {
    User::where('id', DB::table('tenants')->where('id',$this->tenant)->value('owner_id'))->update(['is_demo_account'=>false]);
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
    $this->actingAs($this->platform);
    $before = (array) DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->first();
    $payment = reversalPayment($this);
    $original = (array) DB::table('platform_subscription_events')->find($payment);
    $this->travel(1)->days();
    $url = '/api/v1/platform/subscription-payments/'.$payment;
    $this->getJson($url.'/reversal-preview')->assertOk()->assertJsonPath('payment.amount_minor', 14900000);
    $this->postJson($url.'/reverse', [...reversalPayload(), 'confirmed' => false])->assertUnprocessable();
    $id = $this->postJson($url.'/reverse', reversalPayload())->assertCreated()->json('id');
    $this->postJson($url.'/reverse', reversalPayload())->assertOk()->assertJsonPath('id', $id);
    $this->postJson($url.'/reverse', [...reversalPayload(), 'reason' => 'Berbeda'])->assertConflict();
    $this->postJson($url.'/reverse', reversalPayload('d'))->assertConflict();
    $this->assertDatabaseHas('tenant_subscriptions', array_intersect_key($before, array_flip(['tenant_id', 'subscription_plan_id', 'status', 'ends_at'])));
    expect((array) DB::table('platform_subscription_events')->find($payment))->toEqual($original);
    $cash = DB::table('platform_cash_entries')->where('source', 'subscription_refund')->first();
    expect($cash->amount_minor)->toBe(14900000);
    $this->postJson('/api/v1/platform/cashflow/entries/'.$cash->id.'/void', ['request_key' => str_repeat('f', 32), 'reason' => 'Tidak boleh'])->assertConflict();
    $this->getJson('/api/v1/platform/subscription-report?include_demo=1&start='.now()->subDays(1)->toDateString().'&end='.now()->toDateString())
        ->assertOk()->assertJsonPath('totals.amount_minor', 14900000)->assertJsonPath('totals.refund_minor', 14900000)->assertJsonPath('totals.net_minor', 0);
    $this->getJson('/api/v1/platform/cashflow?include_demo=1&date='.now()->timezone('Asia/Jakarta')->toDateString())->assertOk()->assertJsonPath('totals.expense_minor', 14900000);
    $this->assertDatabaseCount('subscription_payment_reversals', 1);
    $this->assertDatabaseCount('cashflow_entries', 0);
});

test('subscription reversals enforce latest first and refuse changed or incomplete snapshots', function () {
    $this->actingAs($this->platform);
    $first = reversalPayment($this);
    $second = reversalPayment($this, 'b');
    $url = '/api/v1/platform/subscription-payments/';
    $this->postJson($url.$first.'/reverse', reversalPayload())->assertConflict();
    $this->postJson($url.$second.'/reverse', reversalPayload())->assertCreated();
    $this->postJson($url.$first.'/reverse', reversalPayload('d'))->assertCreated();
    $third = reversalPayment($this, 'e');
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['status' => 'inactive']);
    $this->postJson($url.$third.'/reverse', reversalPayload('f'))->assertConflict();
    DB::table('platform_subscription_events')->where('id', $third)->update(['after_snapshot' => '{}']);
    $this->getJson($url.$third.'/reversal-preview')->assertConflict();
    $this->assertDatabaseCount('subscription_payment_reversals', 2);
});

test('reversal endpoints reject branch accounts and free reversal creates no cash expense', function () {
    $path = '/api/v1/platform/subscription-payments/1';
    $this->getJson($path.'/reversal-preview')->assertUnauthorized();
    $this->actingAs(User::where('email', 'admin@kasiraja.test')->firstOrFail());
    $this->getJson($path.'/reversal-preview')->assertForbidden();
    $this->postJson($path.'/reverse', reversalPayload())->assertForbidden();
    $this->actingAs($this->platform);
    $payment = reversalPayment($this, 'a', 0);
    $this->postJson('/api/v1/platform/subscription-payments/'.$payment.'/reverse', reversalPayload())->assertCreated();
    $this->assertDatabaseCount('platform_cash_entries', 0);
});

test('reversal voids pending referral commission but blocks already paid commission', function () {
    $this->actingAs($this->platform);
    $payment = reversalPayment($this);
    $owner = DB::table('tenants')->where('id', $this->tenant)->value('owner_id');
    $code = DB::table('referral_codes')->insertGetId(['code' => 'REV-QA', 'name' => 'QA', 'referrer_tenant_id' => $this->tenant, 'referrer_user_id' => $owner, 'rate_bps' => 1000, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $attribution = DB::table('tenant_referrals')->insertGetId(['tenant_id' => $this->tenant, 'referral_code_id' => $code, 'code_snapshot' => 'REV-QA', 'rate_bps' => 1000, 'is_demo' => true, 'created_at' => now()]);
    $commission = DB::table('referral_commissions')->insertGetId(['tenant_referral_id' => $attribution, 'platform_subscription_event_id' => $payment, 'source_amount_minor' => 14900000, 'amount_minor' => 1490000, 'status' => 'paid', 'is_demo' => true, 'created_at' => now()]);
    $path = '/api/v1/platform/subscription-payments/'.$payment;
    $this->getJson($path.'/reversal-preview')->assertConflict();
    $this->postJson($path.'/reverse', reversalPayload())->assertConflict();
    $this->assertDatabaseCount('platform_cash_entries', 0);
    DB::table('referral_commissions')->where('id', $commission)->update(['status' => 'pending']);
    $this->postJson($path.'/reverse', reversalPayload())->assertCreated();
    $this->assertDatabaseHas('referral_commissions', ['id' => $commission, 'status' => 'void']);
    $this->assertDatabaseHas('referral_events', ['commission_id' => $commission, 'action' => 'commission_voided', 'actor_id' => $this->platform->id]);
    $this->postJson('/api/v1/platform/referral-commissions/'.$commission.'/payout', ['request_key' => str_repeat('f', 32), 'reference' => 'VOID-COMMISSION', 'confirmed' => true])->assertConflict();
});

test('reversal refuses reused payment references and reports the refund on its own local day', function () {
    User::where('id', DB::table('tenants')->where('id',$this->tenant)->value('owner_id'))->update(['is_demo_account'=>false]);
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
    $this->actingAs($this->platform);
    $payment = reversalPayment($this);
    $path = '/api/v1/platform/subscription-payments/'.$payment.'/reverse';
    $this->postJson($path, [...reversalPayload(), 'reference' => ' sub-A '])->assertConflict();
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
    $this->postJson($path, reversalPayload())->assertCreated();
    $report = '/api/v1/platform/subscription-report?start=2026-12-02&end=2026-12-02';
    $this->getJson($report)->assertOk()->assertJsonPath('totals.refund_minor', 14900000);
    $this->getJson($report.'&include_demo=1')->assertOk()->assertJsonPath('totals.amount_minor', 0)->assertJsonPath('totals.refund_minor', 14900000)->assertJsonPath('totals.net_minor', -14900000);
    $csv = $this->get($report.'&include_demo=1&format=csv')->assertOk()->streamedContent();
    expect($csv)->toContain('2026-12-02,0,0.00,')->toContain(',1,149000.00,-149000.00');
    $this->getJson('/api/v1/platform/subscription-history')->assertOk()->assertJsonPath('data.1.reversal_id', DB::table('subscription_payment_reversals')->value('id'));
});

test('reversing an initial activation leaves an inactive record and retains tenant data', function () {
    $this->actingAs($this->platform);
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->delete();
    $payment = reversalPayment($this);
    $this->postJson('/api/v1/platform/subscription-payments/'.$payment.'/reverse', reversalPayload())->assertCreated();
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'status' => 'inactive']);
    $this->assertDatabaseHas('tenants', ['id' => $this->tenant]);
    expect(DB::table('merchants')->where('tenant_id', $this->tenant)->count())->toBeGreaterThan(0);
});


test('active monthly renewal starts at current expiry and expired accounts reset the anchor', function () {
    Carbon::setTestNow(Carbon::parse('2028-02-10 08:00:00', 'UTC'));
    try {
        $plan = (object) ['id' => 100, 'period_unit' => 'month', 'billing_days' => 30, 'price_minor' => 14900000];
        $sub = (object) ['status' => 'active', 'subscription_plan_id' => 100, 'ends_at' => '2028-02-29 05:00:00', 'billing_anchor' => 31];
        $preview = \App\Domains\Subscription\SubscriptionPreview::calculate($this->tenant, $plan, $sub, ['starts_on' => '2028-04-01', 'periods' => 1]);
        expect($preview['starts_at'])->toBe('2028-02-29 05:00:00');
        expect($preview['ends_at'])->toBe('2028-03-31 05:00:00');
        $sub->ends_at = '2028-01-31 05:00:00';
        $preview = \App\Domains\Subscription\SubscriptionPreview::calculate($this->tenant, $plan, $sub, ['starts_on' => '2028-02-10', 'periods' => 1]);
        expect($preview['billing_anchor'])->toBe(10);
        expect(substr($preview['ends_at'], 0, 10))->toBe('2028-03-09'); // Midnight Jakarta, stored in UTC.
    } finally {
        Carbon::setTestNow();
    }
});
