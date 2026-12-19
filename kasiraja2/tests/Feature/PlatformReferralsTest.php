<?php

use App\Domains\Subscription\ReferralProgram;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->withHeaders(['Origin' => 'http://localhost']);
    $this->platform = User::where('email', 'superadmin@kasiraja.test')->firstOrFail();
    $this->partner = User::factory()->create(['is_demo_account' => false]);
    $this->partnerTenant = DB::table('tenants')->insertGetId(['owner_id' => $this->partner->id, 'name' => 'Mitra sintetis', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    $this->codeData = ['code' => 'AJAK-QA', 'name' => 'Rujukan QA', 'referrer_tenant_id' => $this->partnerTenant, 'rate_bps' => 1000];
});

test('referral endpoints refuse guests and ordinary branch accounts', function () {
    $this->getJson('/api/v1/platform/referrals')->assertUnauthorized();
    $this->actingAs($this->partner);
    foreach (['referrals', 'referral-commissions', 'referrals/1/detail'] as $path) {
        $this->getJson('/api/v1/platform/'.$path)->assertForbidden();
    }
    $this->postJson('/api/v1/platform/referrals', $this->codeData)->assertForbidden();
    $this->putJson('/api/v1/platform/referrals/1', [])->assertForbidden();
    $this->postJson('/api/v1/platform/referrals/1/archive', [])->assertForbidden();
    $this->postJson('/api/v1/platform/referral-commissions/1/payout', [])->assertForbidden();
    $this->postJson('/api/v1/platform/referral-commissions/1/void', [])->assertForbidden();
});

test('referral onboarding validates code scope and preserves rate before the first paid activation', function () {
    $this->actingAs($this->platform);
    $code = $this->postJson('/api/v1/platform/referrals', $this->codeData)->assertCreated()->json('id');
    $user = User::factory()->create(['is_demo_account' => false]);
    $payload = ['tenant_name' => 'Tenant referral QA', 'merchant_name' => 'Cabang QA', 'timezone' => 'Asia/Jakarta', 'locale' => 'id', 'referral_code' => 'ajak-qa'];
    $this->actingAs($user)->postJson('/api/v1/onboarding', [...$payload, 'referral_code' => 'MISSING'])->assertUnprocessable();
    expect(DB::table('tenants')->where('owner_id', $user->id)->exists())->toBeFalse();
    $tenant = $this->postJson('/api/v1/onboarding', $payload)->assertCreated()->json('tenant_id');
    $this->postJson('/api/v1/onboarding', $payload)->assertConflict();
    $this->actingAs($this->platform)->putJson('/api/v1/platform/referrals/'.$code, ['name' => 'Tarif baru', 'rate_bps' => 2000, 'reason' => 'Penyesuaian'])->assertOk();
    $this->assertDatabaseHas('tenant_referrals', ['tenant_id' => $tenant, 'rate_bps' => 1000]);
    $plan = DB::table('subscription_plans')->where('is_default',true)->value('id');
    DB::table('subscription_plans')->where('id', $plan)->update(['price_minor' => 10000005]);
    $payment = ['subscription_plan_id' => $plan, 'periods' => 1, 'request_key' => str_repeat('a', 32), 'reference' => 'PAY-QA-1', 'payment_verified' => true, 'expected_price_minor' => 10000005, 'expected_billing_days' => 30];
    $url = '/api/v1/platform/tenants/'.$tenant.'/activate';
    $this->postJson($url, $payment)->assertCreated();
    $this->postJson($url, $payment)->assertOk();
    $this->postJson($url, [...$payment, 'reference' => 'PAY-QA-2', 'request_key' => str_repeat('b', 32)])->assertCreated();
    $this->assertDatabaseCount('referral_commissions', 1);
    $this->assertDatabaseHas('referral_commissions', ['source_amount_minor' => 10000005, 'amount_minor' => 1000000, 'status' => 'pending']);
    $this->getJson('/api/v1/platform/referral-commissions')->assertOk()->assertJsonPath('totals.pending_minor', 1000000);
});

test('payout creates one protected cash expense and paid commission cannot be voided', function () {
    $this->actingAs($this->platform);
    $code = $this->postJson('/api/v1/platform/referrals', $this->codeData)->assertCreated()->json('id');
    $tenant = DB::table('tenants')->where('name', 'KasirAja Demo')->value('id');
    $attribution = DB::table('tenant_referrals')->insertGetId(['tenant_id' => $tenant, 'referral_code_id' => $code, 'code_snapshot' => 'AJAK-QA', 'rate_bps' => 1000, 'is_demo' => false, 'created_at' => now()]);
    $event = DB::table('platform_subscription_events')->insertGetId(['tenant_id' => $tenant, 'subscription_plan_id' => DB::table('subscription_plans')->value('id'), 'kind' => 'payment_verified', 'actor_name' => 'QA', 'amount_minor' => 10000000, 'after_snapshot' => '{}', 'created_at' => now()]);
    $commission = DB::table('referral_commissions')->insertGetId(['tenant_referral_id' => $attribution, 'platform_subscription_event_id' => $event, 'source_amount_minor' => 10000000, 'amount_minor' => 1000000, 'is_demo' => false, 'created_at' => now()]);
    $payload = ['request_key' => str_repeat('c', 32), 'reference' => 'KOMISI-QA-1', 'confirmed' => true, 'notes' => str_repeat('x', 500)];
    $url = '/api/v1/platform/referral-commissions/'.$commission;
    $this->postJson($url.'/payout', [...$payload, 'confirmed' => false])->assertUnprocessable();
    $cash = $this->postJson($url.'/payout', $payload)->assertCreated()->json('cash_entry_id');
    $this->postJson($url.'/payout', $payload)->assertOk()->assertJsonPath('cash_entry_id', $cash);
    $this->postJson($url.'/payout', [...$payload, 'reference' => 'Different'])->assertConflict();
    $this->postJson($url.'/void', ['reason' => 'Coba batal'])->assertConflict();
    $this->assertDatabaseCount('platform_cash_entries', 1);
    $this->assertDatabaseHas('platform_cash_entries', ['id' => $cash, 'source' => 'referral', 'amount_minor' => 1000000, 'direction' => 'out']);
    $this->postJson('/api/v1/platform/cashflow/entries/'.$cash.'/void', ['request_key' => str_repeat('d', 32), 'reason' => 'Tidak boleh'])->assertConflict();
    $this->getJson('/api/v1/platform/cashflow')->assertOk()->assertJsonPath('totals.expense_minor', 1000000);
    $this->assertDatabaseCount('cashflow_entries', 0);
});

test('archived demo and self referral codes are not usable on production onboarding', function () {
    $this->actingAs($this->platform);
    $code = $this->postJson('/api/v1/platform/referrals', $this->codeData)->assertCreated()->json('id');
    $this->postJson('/api/v1/platform/referrals/'.$code.'/archive', ['archived' => true, 'reason' => 'Nonaktif'])->assertOk();
    $payload = ['tenant_name' => 'QA', 'merchant_name' => 'QA', 'timezone' => 'Asia/Jakarta', 'locale' => 'id', 'referral_code' => 'AJAK-QA'];
    $user = User::factory()->create(['is_demo_account' => false]);
    $this->actingAs($user)->postJson('/api/v1/onboarding', $payload)->assertUnprocessable();
    $this->actingAs($this->platform)->postJson('/api/v1/platform/referrals/'.$code.'/archive', ['archived' => false, 'reason' => 'Aktif'])->assertOk();
    // Ownership guard is exercised at the service boundary because owners cannot onboard twice.
    expect(fn () => DB::transaction(fn () => app(ReferralProgram::class)->attribute($this->partnerTenant, $this->partner, 'AJAK-QA')))->toThrow(ValidationException::class);
    $demo = DB::table('tenants')->where('name', 'KasirAja Demo')->value('id');
    $this->actingAs($this->platform)->postJson('/api/v1/platform/referrals', [...$this->codeData, 'code' => 'DEMO-QA', 'referrer_tenant_id' => $demo])->assertCreated();
    $this->actingAs($user)->postJson('/api/v1/onboarding', [...$payload, 'referral_code' => 'DEMO-QA'])->assertUnprocessable();
});

test('free activation earns no commission and voiding pending commission does not create an expense', function () {
    $this->actingAs($this->platform)->postJson('/api/v1/platform/referrals', $this->codeData)->assertCreated();
    $user = User::factory()->create(['is_demo_account' => false]);
    $tenant = $this->actingAs($user)->postJson('/api/v1/onboarding', ['tenant_name' => 'QA', 'merchant_name' => 'QA', 'timezone' => 'Asia/Jakarta', 'locale' => 'id', 'referral_code' => 'AJAK-QA'])->assertCreated()->json('tenant_id');
    $this->actingAs($this->platform);
    $plan = DB::table('subscription_plans')->where('is_default',true)->value('id');
    $payload = ['subscription_plan_id' => $plan, 'periods' => 1, 'request_key' => str_repeat('e', 32), 'reference' => 'FREE-QA', 'payment_verified' => true, 'expected_price_minor' => 0, 'expected_billing_days' => 30];
    $this->postJson('/api/v1/platform/tenants/'.$tenant.'/activate', $payload)->assertCreated();
    $this->assertDatabaseCount('referral_commissions', 0);
    DB::table('subscription_plans')->where('id', $plan)->update(['price_minor' => 199]);
    $this->postJson('/api/v1/platform/tenants/'.$tenant.'/activate', [...$payload, 'request_key' => str_repeat('f', 32), 'reference' => 'PAID-QA', 'expected_price_minor' => 199])->assertCreated();
    $id = DB::table('referral_commissions')->value('id');
    $this->assertDatabaseHas('referral_commissions', ['id' => $id, 'amount_minor' => 19]);
    $this->postJson('/api/v1/platform/referral-commissions/'.$id.'/void', ['reason' => 'Rujukan tidak memenuhi ketentuan'])->assertOk();
    $this->postJson('/api/v1/platform/referral-commissions/'.$id.'/payout', ['request_key' => str_repeat('a', 32), 'reference' => 'VOID-QA', 'confirmed' => true])->assertConflict();
    $this->assertDatabaseCount('platform_cash_entries', 0);
});
