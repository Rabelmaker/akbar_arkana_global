<?php

use App\Console\Commands\CleanRejifyQaFixtures;
use App\Models\User;
use Database\Seeders\RejifyShowcaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('showcase offers twenty readable accounts complete stores and repeatable history', function () {
    Storage::fake('local');
    $this->seed(RejifyShowcaseSeeder::class);
    $accounts = User::where('email', 'like', '%@rejify.test')->get();
    expect($accounts)->toHaveCount(20);
    expect($accounts->where('account_type', 'marketing'))->toHaveCount(2);
    $owner = $accounts->firstWhere('email', 'budi.santoso@rejify.test');
    $tenant = DB::table('tenants')->where('owner_id', $owner->id)->where('is_sandbox', false)->firstOrFail();
    $shop = DB::table('merchants')->where('tenant_id', $tenant->id)->value('id');
    foreach (['products' => 'tenant_id', 'inventory_items' => 'merchant_id', 'sales_orders' => 'merchant_id', 'table_reservations' => 'merchant_id', 'asset_events' => 'merchant_id'] as $table => $column) {
        expect(DB::table($table)->where($column, $column === 'tenant_id' ? $tenant->id : $shop)->count())->toBeGreaterThan(0);
    }
    expect(DB::table('merchant_memberships')->where('merchant_id', $shop)->count())->toBe(2);
    expect(DB::table('tenant_referrals')->count())->toBe(2);
    expect(DB::table('referral_commissions')->where('is_demo', true)->count())->toBe(2);
    $history = DB::table('sales_order_lines')->orderBy('id')->get()->toJson();
    $events = DB::table('platform_subscription_events')->count();
    DB::table('inventory_items')->where('merchant_id', $shop)->where('kind', 'ingredients')->update(['stock_units' => 1230000]);
    $this->seed(RejifyShowcaseSeeder::class);
    expect(DB::table('sales_order_lines')->orderBy('id')->get()->toJson())->toBe($history);
    expect(DB::table('platform_subscription_events')->count())->toBe($events);
    expect(DB::table('inventory_items')->where('merchant_id', $shop)->where('kind', 'ingredients')->value('stock_units'))->toBe(1230000);
    foreach ($accounts->where('account_type', 'marketing') as $marketing) {
        expect(DB::table('tenants')->where('owner_id', $marketing->id)->where('is_sandbox', false)->exists())->toBeFalse();
        expect(DB::table('tenants')->where('owner_id', $marketing->id)->where('is_sandbox', true)->count())->toBe(1);
    }
});

test('QA cleanup retires identified fixtures and preserves real users and histories', function () {
    $qa = User::factory()->create(['name' => 'Operasional QA 12345678-abcd-abcd-abcd-123456789abc', 'email' => 'ops-12345678-abcd-abcd-abcd-123456789abc@example.test']);
    $real = User::factory()->create(['name' => 'Budi Asli', 'email' => 'budi@example.test']);
    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();
    DB::table('platform_audits')->insert(['user_id' => $qa->id, 'action' => 'fixture.history', 'details' => '{}', 'created_at' => now()]);
    $this->artisan('rejify:clean-qa')->assertSuccessful();
    expect($qa->fresh()->deleted_at)->toBeNull();
    $this->artisan('rejify:clean-qa --apply')->assertSuccessful();
    expect($qa->fresh()->deleted_at)->not->toBeNull();
    expect($real->fresh()->deleted_at)->toBeNull();
    expect(CleanRejifyQaFixtures::matches($admin))->toBeFalse();
    $this->assertDatabaseHas('platform_audits', ['user_id' => $qa->id, 'action' => 'fixture.history']);
});

test('dashboard serves only five newest activities and full audit remains paginated', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();
    foreach (range(1, 8) as $n) {
        DB::table('platform_audits')->insert(['user_id' => $admin->id, 'action' => 'activity.'.$n, 'details' => '{}', 'created_at' => now()]);
    }
    $this->actingAs($admin)->getJson('/api/v1/platform/dashboard')->assertOk()->assertJsonCount(5, 'activity')->assertJsonPath('activity.0.action', 'activity.8');
    $this->getJson('/api/v1/platform/audit')->assertOk()->assertJsonPath('total',8);
});
