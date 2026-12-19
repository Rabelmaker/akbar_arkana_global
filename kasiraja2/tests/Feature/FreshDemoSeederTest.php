<?php

use App\Domains\Operations\DemoReset;
use App\Domains\Tenancy\AccountBranch;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaFreshDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('fresh demo contains fifty products with complete real valuation snapshots and is repeatable', function () {
    Storage::fake('local');
    Http::fake();
    $this->seed(KasirAjaFreshDemoSeeder::class);
    $tenant = DB::table('tenants')->where('name', 'KasirAja Demo')->firstOrFail();
    $shops = DB::table('merchants')->where('tenant_id', $tenant->id)->pluck('id');
    expect(DB::table('catalog_translations')->where('tenant_id', $tenant->id)->where('source_text', 'Susu segar')->value('translated_text'))->toBe('Fresh milk');
    Http::assertNothingSent();
    expect(DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->count())->toBe(50);
    $orders = DB::table('sales_orders')->whereIn('merchant_id', $shops)->pluck('id');
    expect($orders->count())->toBeGreaterThanOrEqual(50);
    expect(DB::table('sales_order_lines')->whereIn('order_id', $orders)->whereNull('cost_snapshot')->pluck('product_name')->all())->toBe([]);
    $this->seed(KasirAjaFreshDemoSeeder::class);
    expect(DB::table('sales_orders')->whereIn('merchant_id', $shops)->count())->toBe($orders->count());
});

test('demo reset archives only verified fixtures and stale branch sessions recover without changing passwords', function () {
    $this->seed(KasirAjaSaasSeeder::class);
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $old = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $hash = $owner->password;
    $real = User::factory()->create();
    $realTenant = DB::table('tenants')->insertGetId(['owner_id' => $real->id, 'name' => 'Real fixture preserved', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    $reset = app(DemoReset::class);
    $reset->reset($reset->token());
    Storage::fake('local');
    $this->seed(KasirAjaFreshDemoSeeder::class);
    expect($owner->fresh()->password)->toBe($hash);
    $this->assertDatabaseHas('tenants', ['id' => $realTenant, 'owner_id' => $real->id, 'name' => 'Real fixture preserved']);
    $request = Request::create('/');
    $request->setLaravelSession(app('session')->driver());
    $request->session()->put('merchant_id', $old);
    $request->setUserResolver(fn () => $owner->fresh());
    $active = app(AccountBranch::class)->assigned($request);
    expect($active)->not->toBe($old);
    expect(DB::table('merchants')->where('id', $active)->value('archived_at'))->toBeNull();
});
