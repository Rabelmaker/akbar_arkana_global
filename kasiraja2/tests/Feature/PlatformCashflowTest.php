<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaPlatformDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->admin = User::factory()->create(['is_platform_admin' => true, 'is_demo_account' => false]);
    $this->entry = ['request_key' => str_repeat('a', 32), 'title' => 'Hosting sintetis', 'amount' => '100.25', 'direction' => 'out', 'method' => 'transfer', 'category' => 'hosting', 'occurred_at' => '2026-12-01T10:30'];
    $this->url = '/api/v1/platform/cashflow';
});

test('platform cashflow rejects guests and branch accounts for every operation', function () {
    $this->getJson($this->url)->assertUnauthorized();
    $this->actingAs(User::where('email', 'admin@kasiraja.test')->firstOrFail());
    $this->getJson($this->url)->assertForbidden();
    $this->postJson($this->url.'/entries', $this->entry)->assertForbidden();
    $this->getJson($this->url.'/entries/1')->assertForbidden();
    $this->putJson($this->url.'/entries/1', $this->entry)->assertForbidden();
    $this->postJson($this->url.'/entries/1/void')->assertForbidden();
    $this->get('/platform/cashflow')->assertForbidden();
});

test('manual platform entries are idempotent and corrections preserve their history', function () {
    $this->actingAs($this->admin);
    $id = $this->postJson($this->url.'/entries', $this->entry)->assertCreated()->assertJsonPath('amount_minor', 10025)->json('id');
    $this->postJson($this->url.'/entries', $this->entry)->assertOk()->assertJsonPath('id', $id);
    $this->admin->forceFill(['name' => 'Nama petugas diperbarui'])->save();
    $this->postJson($this->url.'/entries', $this->entry)->assertOk()->assertJsonPath('id', $id);
    $this->postJson($this->url.'/entries', [...$this->entry, 'amount' => '100'])->assertConflict();
    $this->assertDatabaseHas('platform_cash_entries', ['id' => $id, 'occurred_at' => '2026-12-01 03:30:00']);
    $changed = [...$this->entry, 'request_key' => str_repeat('b', 32), 'amount' => '150.50', 'reason' => 'Bukti hosting dikoreksi'];
    $next = $this->putJson($this->url.'/entries/'.$id, $changed)->assertCreated()->assertJsonPath('replaces_id', $id)->json('id');
    $this->putJson($this->url.'/entries/'.$id, $changed)->assertOk()->assertJsonPath('id', $next);
    $this->getJson($this->url.'?date=2026-12-01')->assertOk()->assertJsonPath('totals.expense_minor', 15050)->assertJsonPath('totals.net_minor', -15050)->assertJsonCount(2, 'entries.data');
    $this->getJson($this->url.'/entries/'.$next)->assertOk()->assertJsonPath('previous.amount_minor', 10025)->assertJsonPath('previous.void_reason', 'Bukti hosting dikoreksi');
    $this->getJson($this->url.'/entries/'.$id)->assertOk()->assertJsonPath('next.id', $next);
    $void = ['request_key' => str_repeat('c', 32), 'reason' => 'Tidak jadi dibayar'];
    $this->postJson($this->url.'/entries/'.$next.'/void', $void)->assertOk();
    $this->postJson($this->url.'/entries/'.$next.'/void', $void)->assertOk();
    $this->postJson($this->url.'/entries/'.$next.'/void', [...$void, 'reason' => 'Alasan berbeda'])->assertConflict();
    $this->putJson($this->url.'/entries/'.$next, [...$changed, 'request_key' => str_repeat('d', 32)])->assertConflict();
    $this->getJson($this->url.'?date=2026-12-01')->assertJsonPath('totals.expense_minor', 0);
    $this->assertDatabaseCount('platform_cash_entries', 2);
    $this->assertDatabaseCount('cashflow_entries', 0);
});

test('subscription receipts appear once and demo entries are separated from the main ledger', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->create(['is_demo_account' => false]);
    $tenant = DB::table('tenants')->insertGetId(['owner_id' => $owner->id, 'name' => 'Tenant QA Platform', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    $demoTenant = DB::table('tenants')->where('name', 'KasirAja Demo')->value('id');
    foreach ([[$tenant, '2026-11-30 17:00:00', 100000], [$tenant, '2026-12-01 16:59:59', 200000], [$tenant, '2026-12-01 17:00:00', 900000], [$demoTenant, '2026-12-01 12:00:00', 400000]] as [$target, $time, $amount]) {
        DB::table('platform_subscription_events')->insert(['tenant_id' => $target, 'subscription_plan_id' => DB::table('subscription_plans')->value('id'), 'actor_name' => 'QA', 'kind' => 'payment_verified', 'amount_minor' => $amount, 'after_snapshot' => '{}', 'created_at' => $time]);
    }
    $this->postJson($this->url.'/entries', $this->entry)->assertCreated();
    $this->getJson($this->url.'?date=2026-12-01')->assertOk()->assertJsonPath('totals.income_minor', 300000)->assertJsonPath('totals.net_minor', 289975)->assertJsonCount(3, 'entries.data');
    $this->getJson($this->url.'?date=2026-12-01&search=missing')->assertJsonCount(0, 'entries.data')->assertJsonPath('totals.income_minor', 300000);
    $this->getJson($this->url.'?date=2026-12-01&include_demo=1')->assertJsonPath('totals.income_minor', 300000);
    $this->getJson($this->url.'?date=2026-12-01')->assertJsonPath('totals.income_minor', 300000);
    $this->assertDatabaseCount('platform_cash_entries', 1);
    $this->actingAs(User::where('email', 'superadmin@kasiraja.test')->firstOrFail());
    $demo = $this->postJson($this->url.'/entries', [...$this->entry, 'request_key' => str_repeat('e', 32)])->assertCreated()->json('id');
    $this->assertDatabaseHas('platform_cash_entries', ['id' => $demo, 'is_demo' => true]);
    $this->getJson($this->url.'?date=2026-12-01')->assertJsonPath('totals.expense_minor', 10025);
    $this->getJson($this->url.'?date=2026-12-01&include_demo=1')->assertJsonPath('totals.expense_minor', 10025);
});

test('platform manual entries validate money and correction reasons', function () {
    $this->actingAs($this->admin);
    foreach (['0', '-1', '1.123', '1e5'] as $amount) {
        $this->postJson($this->url.'/entries', [...$this->entry, 'amount' => $amount])->assertUnprocessable();
    }
    $this->postJson($this->url.'/entries', [...$this->entry, 'category' => 'subscription'])->assertUnprocessable();
    $id = $this->postJson($this->url.'/entries', $this->entry)->assertCreated()->json('id');
    $this->putJson($this->url.'/entries/'.$id, [...$this->entry, 'request_key' => str_repeat('b', 32)])->assertUnprocessable();
    $this->postJson($this->url.'/entries/'.$id.'/void', ['request_key' => str_repeat('c', 32)])->assertUnprocessable();
    $this->getJson($this->url.'/entries/999999')->assertNotFound();
});

test('platform cashflow fixtures remain separate and reseeding preserves cancellations', function () {
    $this->seed(KasirAjaPlatformDemoSeeder::class);
    $this->seed(KasirAjaPlatformDemoSeeder::class);
    $this->assertDatabaseCount('platform_cash_entries', 2);
    $this->actingAs(User::where('email', 'demo.platform@kasiraja.test')->firstOrFail());
    $id = DB::table('platform_cash_entries')->where('direction', 'out')->value('id');
    $this->postJson($this->url.'/entries/'.$id.'/void', ['request_key' => str_repeat('f', 32), 'reason' => 'Pembatalan demo'])->assertOk();
    $this->seed(KasirAjaPlatformDemoSeeder::class);
    $this->assertDatabaseHas('platform_cash_entries', ['id' => $id, 'void_reason' => 'Pembatalan demo']);
    $this->assertDatabaseCount('platform_cash_entries', 2);
});

test('cashflow CSV includes every filtered record across pages',function(){
 $this->actingAs($this->admin);
 for($i=0;$i<12;$i++){
  $this->postJson($this->url.'/entries',[...$this->entry,'request_key'=>str_pad((string)$i,32,'0',STR_PAD_LEFT),'title'=>'=Fixture '.$i])->assertCreated();
 }
 $r=$this->get($this->url.'?date=2026-12-01&search=Fixture&export=1&per_page=10')->assertOk();
 $csv=$r->streamedContent();
 expect(substr_count($csv,'Fixture'))->toBe(12)->and($csv)->toContain("'=Fixture");
});


test('sandbox subscription events are excluded even when their owner is not marked demo', function () {
    $owner=User::factory()->create(['is_demo_account'=>false]);
    $tenant=DB::table('tenants')->insertGetId(['owner_id'=>$owner->id,'name'=>'Sandbox ledger fixture','is_sandbox'=>true,'locale'=>'id','created_at'=>now(),'updated_at'=>now()]);
    DB::table('platform_subscription_events')->insert(['tenant_id'=>$tenant,'subscription_plan_id'=>DB::table('subscription_plans')->value('id'),'actor_name'=>'Sandbox fixture','kind'=>'payment_verified','amount_minor'=>1234500,'after_snapshot'=>'{}','created_at'=>'2026-12-01 03:00:00']);
    $this->actingAs($this->admin)->getJson($this->url.'?date=2026-12-01&include_demo=1')->assertOk()->assertJsonPath('totals.income_minor',0)->assertJsonCount(0,'entries.data');
    $this->getJson('/api/v1/platform/subscription-report?start=2026-12-01&end=2026-12-01&include_demo=1')->assertOk()->assertJsonPath('totals.amount_minor',0);
    expect($this->get($this->url.'?date=2026-12-01&include_demo=1&export=1')->streamedContent())->not->toContain('Sandbox ledger fixture');
});
