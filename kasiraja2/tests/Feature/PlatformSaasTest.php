<?php

use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\GatewayPayments;
use App\Domains\Platform\PlatformSettings;
use App\Domains\Platform\Xendit;
use App\Domains\Subscription\StorePlanCatalog;
use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->seed(KasirAjaSaasSeeder::class);
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->platform = User::where('is_platform_admin', true)->firstOrFail();
    $this->shop = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->tenant = (int) DB::table('merchants')->where('id', $this->shop)->value('tenant_id');
    $this->headers = ['Origin' => 'http://localhost'];
    $this->actingAs($this->owner)->withSession(['merchant_id' => $this->shop]);
});
function saasPlan(string $code)
{
    return DB::table('subscription_plans')->where('code', $code)->where('published', true)->firstOrFail();
}
function saasGateway()
{
    config(['gateway.enabled' => true, 'gateway.secret' => 'synthetic', 'gateway.webhook_token' => 'fixture-callback', 'gateway.business_id' => 'master-fixture', 'app.url' => 'https://fixture.example']);
}

test('owner can request manual renewal once without activating or calling a gateway', function () {
    config(['gateway.enabled' => false]);
    Http::preventStrayRequests();
    Http::fake();
    $before = (array) DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->first();
    $body = ['plan_id' => saasPlan('pro')->id, 'request_key' => str_repeat('9', 32)];
    $url = '/api/v1/billing/renewal-requests';
    $this->postJson($url, $body, $this->headers)->assertOk()->assertJsonPath('requested', true);
    $this->postJson($url, $body, $this->headers)->assertOk();
    expect(DB::table('platform_audits')->where('action', 'subscription.renewal_requested')->count())->toBe(1);
    expect((array) DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->first())->toBe($before);
    $this->assertDatabaseCount('gateway_payments', 0);
    $this->postJson($url, [...$body, 'plan_id' => saasPlan('starter')->id], $this->headers)->assertConflict();
    Http::assertNothingSent();
    $staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->actingAs($staff)->postJson($url, [...$body, 'request_key' => str_repeat('8', 32)], $this->headers)->assertNotFound();
    $plan = saasPlan('pro');
    $this->actingAs($this->platform)->getJson('/api/v1/platform/audit')->assertOk()->assertSee('subscription.renewal_requested');
    $this->postJson('/api/v1/platform/tenants/'.$this->tenant.'/activate', [
        'subscription_plan_id' => $plan->id, 'periods' => 1, 'request_key' => str_repeat('7', 32),
        'reference' => 'MANUAL-RENEWAL-REQUEST-FIXTURE', 'payment_verified' => true,
        'expected_price_minor' => $plan->price_minor, 'expected_billing_days' => $plan->billing_days,
    ], $this->headers)->assertCreated();
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'status' => 'active', 'subscription_plan_id' => $plan->id]);
});
test('platform settings and audit require platform admin and never expose credentials', function () {
    $this->getJson('/api/v1/platform/dashboard')->assertForbidden();
    $this->putJson('/api/v1/platform/settings/trial', ['enabled' => true, 'days' => 30, 'plan_code' => 'growth'], $this->headers)->assertForbidden();
    $this->actingAs($this->platform);
    $this->putJson('/api/v1/platform/settings/trial', ['enabled' => true, 'days' => 30, 'plan_code' => 'growth'], $this->headers)->assertOk()->assertJsonPath('days', 30);
    $this->getJson('/api/v1/platform/audit')->assertOk()->assertJsonPath('data.0.action', 'settings.trial');
    $this->getJson('/api/v1/platform/settings/ai')->assertOk()->assertDontSee('api_key');
    $this->actingAs($this->owner);
    $this->get('/api/v1/ai/'.$this->shop.'/settings', $this->headers)->assertForbidden();
});
test('new packages seed idempotently and edit creates immutable plan version', function () {
    $before = saasPlan('pro');
    $this->seed(KasirAjaSaasSeeder::class);
    expect(DB::table('subscription_plans')->whereNotNull('code')->where('code', '!=', 'default-store')->count())->toBe(3);
    $this->actingAs($this->platform);
    $body = array_intersect_key((array) $before, array_flip(['name', 'price_minor', 'billing_days', 'user_limit', 'merchant_limit', 'product_limit', 'trial_days', 'staff_invitations', 'is_default']));
    $body['price_minor'] = 34900000;
    $response = $this->putJson('/api/v1/platform/plans/'.$before->id, $body, $this->headers)->assertCreated();
    expect($response->json('version'))->toBe(2);
    $this->assertDatabaseHas('subscription_plans', ['id' => $before->id, 'price_minor' => 29900000, 'published' => false]);
    expect(saasPlan('pro')->price_minor)->toBe(34900000);
});
test('trial configuration only affects new tenants and cannot restart an existing trial', function () {
    $settings = app(PlatformSettings::class);
    $settings->set('trial', ['enabled' => true, 'days' => 21, 'plan_code' => 'growth']);
    $new = DB::table('tenants')->insertGetId(['owner_id' => $this->owner->id, 'name' => 'Trial fixture', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
    app(TenantEntitlements::class)->startTrial($new);
    $s = DB::table('tenant_subscriptions')->where('tenant_id', $new)->first();
    expect($s->subscription_plan_id)->toBe(saasPlan('growth')->id);
    $end = $s->ends_at;
    $settings->set('trial', ['enabled' => false, 'days' => 0, 'plan_code' => 'pro']);
    app(TenantEntitlements::class)->startTrial($new);
    expect(DB::table('tenant_subscriptions')->where('tenant_id', $new)->value('ends_at'))->toBe($end);
});
test('starter feature locks are enforced by server and maintenance preserves reads', function () {
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['subscription_plan_id' => saasPlan('starter')->id, 'status' => 'active', 'ends_at' => now()->addDays(30)]);
    $this->getJson('/api/v1/operations/'.$this->shop.'/ingredients', $this->headers)->assertForbidden()->assertJsonPath('code', 'PLAN_FEATURE_LOCKED');
    app(PlatformSettings::class)->set('maintenance', ['enabled' => true, 'title' => 'Maintenance', 'message' => 'Tunggu sebentar', 'starts_at' => null, 'ends_at' => null]);
    $this->postJson('/api/v1/catalog/'.$this->shop.'/categories', ['name' => 'Blocked'], $this->headers)->assertStatus(503)->assertJsonPath('code', 'PLATFORM_MAINTENANCE');
    $this->getJson('/api/v1/merchant-context', $this->headers)->assertOk();
    $this->getJson('/api/v1/public/notices')->assertOk()->assertJsonPath('maintenance.message', 'Tunggu sebentar');
    $this->actingAs($this->platform);
    $this->getJson('/api/v1/platform/dashboard')->assertOk();
});
test('marketing SEO is server rendered and private pages stay noindex', function () {
    $this->get('/')->assertOk()->assertSee('Kelola kasir')->assertSee('application/ld+json', false);
    $this->get('/pricing')->assertOk()->assertSee('Rp 99.000')->assertSee('Rekomendasi');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/platform');
    $this->get('/dashboard')->assertOk()->assertSee('noindex,nofollow', false);
});
test('sandbox is isolated reset archives only its own synthetic tenant', function () {
    Http::fake();
    Storage::fake('local');
    $this->postJson('/api/v1/platform/sandbox', [], $this->headers)->assertForbidden();
    $this->actingAs($this->platform);
    $created = $this->postJson('/api/v1/platform/sandbox', [], $this->headers)->assertOk()->json();
    $sandbox = $created['tenant']['id'];
    expect($sandbox)->not->toBe($this->tenant);
    $this->assertDatabaseHas('tenants', ['id' => $sandbox, 'is_sandbox' => true]);
    $this->postJson('/api/v1/platform/sandbox/enter', [], $this->headers)->assertOk();
    $this->getJson('/api/v1/merchant-context', $this->headers)->assertOk()->assertJsonPath('sandbox', true);
    $this->postJson('/api/v1/platform/sandbox/reset', ['confirmation' => 'wrong'], $this->headers)->assertUnprocessable();
    $this->postJson('/api/v1/platform/sandbox/reset', ['confirmation' => 'RESET SANDBOX'], $this->headers)->assertOk();
    $this->assertDatabaseHas('merchants', ['id' => $this->shop, 'archived_at' => null]);
    Http::assertNothingSent();
});
test('subscription webhook verifies account amount and repeated delivery activates only once', function () {
    saasGateway();
    $amount = 1;
    Http::fake(function ($request) use (&$amount) {
        if ($request->method() === 'POST') {
            return Http::response(['payment_session_id' => 'ps-fixture', 'payment_link_url' => 'https://xen.to/fixture'], 201);
        }$p = DB::table('gateway_payments')->where('provider_id', 'ps-fixture')->first();

        return Http::response(['reference_id' => $p->id, 'business_id' => 'master-fixture', 'currency' => 'IDR', 'amount' => $amount, 'status' => 'COMPLETED']);
    });
    $invoice = $this->postJson('/api/v1/billing/invoices', ['plan_id' => saasPlan('starter')->id, 'request_key' => str_repeat('a', 32)], $this->headers)->assertOk()->json();
    expect(DB::table('gateway_payments')->where('id', $invoice['id'])->value('status'))->toBe('pending');
    $payload = ['event' => 'payment_session.completed', 'business_id' => 'master-fixture', 'data' => ['payment_session_id' => 'ps-fixture']];
    $this->postJson('/api/v1/gateway/webhook', $payload)->assertUnauthorized();
    $verified = ['reference_id' => $invoice['id'], 'business_id' => 'master-fixture', 'currency' => 'IDR', 'amount' => 99000, 'status' => 'COMPLETED'];
    $this->postJson('/api/v1/gateway/webhook', $payload, ['x-callback-token' => 'fixture-callback'])->assertUnprocessable();
    $amount = 99000;
    foreach ([1, 2] as $i) {
        $this->postJson('/api/v1/gateway/webhook', $payload, ['x-callback-token' => 'fixture-callback'])->assertOk();
    }expect(DB::table('platform_subscription_events')->where('reference', 'XENDIT-'.$invoice['id'])->count())->toBe(1);
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'subscription_plan_id' => saasPlan('starter')->id, 'status' => 'active']);
});
test('upgrade uses integer prorata and downgrade is deferred without deleting data', function () {
    saasGateway();
    $this->travelTo(now()->startOfDay());
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['subscription_plan_id' => saasPlan('growth')->id, 'status' => 'active', 'ends_at' => now()->addDays(15)]);
    Http::fake(['*/sessions' => Http::response(['payment_session_id' => 'ps-upgrade', 'payment_link_url' => 'https://xen.to/fixture'], 201)]);
    $invoice = $this->postJson('/api/v1/billing/invoices', ['plan_id' => saasPlan('pro')->id, 'request_key' => str_repeat('b', 32)], $this->headers)->assertOk()->assertJsonPath('amount_minor', intdiv(5000000 * 15 * 86400 + intdiv((int) now()->addDays(15)->subMonthNoOverflow()->diffInSeconds(now()->addDays(15)) * 100, 2), (int) now()->addDays(15)->subMonthNoOverflow()->diffInSeconds(now()->addDays(15)) * 100) * 100)->json();
    app(GatewayPayments::class)->apply(DB::table('gateway_payments')->find($invoice['id']), ['status' => 'COMPLETED']);
    $this->postJson('/api/v1/billing/invoices', ['plan_id' => saasPlan('starter')->id, 'request_key' => str_repeat('c', 32)], $this->headers)->assertOk()->assertJsonPath('scheduled', true);
    $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $this->tenant, 'subscription_plan_id' => saasPlan('pro')->id, 'next_plan_id' => saasPlan('starter')->id]);
    $this->travel(16)->days();
    expect(app(TenantEntitlements::class)->subscription($this->tenant)->plan_id)->toBe(saasPlan('starter')->id);
});

test('provider timeout preserves the invoice and retry uses the same reference', function () {
    saasGateway();
    $attempts = 0;
    $refs = [];
    Http::fake(function ($r) use (&$attempts, &$refs) {
        $attempts++;
        $refs[] = $r['reference_id'];
        if ($attempts === 1) {
            throw new ConnectionException('synthetic timeout');
        }

        return Http::response(['payment_session_id' => 'ps-retry', 'payment_link_url' => 'https://xen.to/retry'], 201);
    });
    $body = ['plan_id' => saasPlan('starter')->id, 'request_key' => str_repeat('e', 32)];
    $first = $this->postJson('/api/v1/billing/invoices', $body, $this->headers)->assertStatus(503)->json();
    $second = $this->postJson('/api/v1/billing/invoices', $body, $this->headers)->assertOk()->json();
    expect($first['id'])->toBe($second['id']);
    expect($refs[0])->toBe($refs[1]);
    expect(DB::table('gateway_payments')->where('tenant_id', $this->tenant)->count())->toBe(1);
});

test('gateway order verifies payment but leaves fulfillment confirmation to cashier', function () {
    saasGateway();
    DB::table('gateway_accounts')->insert(['tenant_id' => $this->tenant, 'business_id' => 'merchant-fixture', 'status' => 'LIVE', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('merchants')->where('id', $this->shop)->update(['qris_mode' => 'gateway']);
    $catalog = '/api/v1/catalog/'.$this->shop;
    $cat = $this->postJson($catalog.'/categories', ['name' => 'Gateway fixture', 'parent_id' => null], $this->headers)->assertCreated()->json('id');
    $product = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Gateway menu', 'sku' => 'GATEWAY-FIXTURE', 'category_id' => $cat, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $this->headers)->assertCreated()->json('id');
    $link = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Gateway fixture'], $this->headers)->assertCreated()->json('url');
    $token = basename($link);
    $order = $this->postJson('/api/v1/menu/'.$token.'/checkout', ['request_id' => str_repeat('a', 32), 'customer_name' => 'Fixture', 'fulfillment' => 'takeaway', 'items' => [['product_id' => $product, 'quantity' => 1, 'addon_ids' => []]], 'expected_total_minor' => 10000], $this->headers)->assertCreated()->json();
    $tracking = basename($order['tracking_url']);
    Http::fake(function ($r) {
        if ($r->method() === 'POST') {
            return Http::response(['payment_session_id' => 'ps-order', 'payment_link_url' => 'https://xen.to/order'], 201);
        }$p = DB::table('gateway_payments')->where('provider_id', 'ps-order')->first();

        return Http::response(['reference_id' => $p->id, 'business_id' => 'merchant-fixture', 'currency' => 'IDR', 'amount' => 100, 'status' => 'COMPLETED']);
    });
    $invoice = $this->postJson('/api/v1/gateway/orders/'.$tracking, ['request_key' => str_repeat('b', 32)], $this->headers)->assertOk()->json();
    $event = ['event' => 'payment_session.completed', 'business_id' => 'merchant-fixture', 'data' => ['payment_session_id' => 'ps-order']];
    $this->postJson('/api/v1/gateway/webhook', [...$event, 'business_id' => 'wrong-account'], ['x-callback-token' => 'fixture-callback'])->assertUnprocessable();
    $this->postJson('/api/v1/gateway/webhook', $event, ['x-callback-token' => 'fixture-callback'])->assertOk();
    $this->assertDatabaseHas('sales_orders', ['id' => $order['id'], 'status' => 'awaiting_verification', 'stock_pending' => true]);
    expect(DB::table('cashflow_entries')->where('order_id', $order['id'])->count())->toBe(0);
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['ends_at' => now()->subDay(), 'status' => 'inactive']);
    app(PlatformSettings::class)->set('maintenance', ['enabled' => true, 'starts_at' => null, 'ends_at' => null]);
    $this->postJson('/api/v1/cash/'.$this->shop.'/shifts', ['request_id' => str_repeat('c', 32), 'name' => 'Gateway shift', 'opening_amount' => '0'], $this->headers)->assertCreated();
    $part = DB::table('order_payment_parts')->where('order_id', $order['id'])->value('id');
    $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$order['id'].'/parts/'.$part.'/pay', ['request_id' => str_repeat('d', 32), 'method' => 'cash', 'approve' => false, 'reason' => 'reject'], $this->headers)->assertStatus(409);
    $this->postJson('/api/v1/pos/'.$this->shop.'/orders/'.$order['id'].'/parts/'.$part.'/pay', ['request_id' => str_repeat('e', 32), 'method' => 'cash', 'approve' => true], $this->headers)->assertOk()->assertJsonPath('status', 'queued');
    $this->assertDatabaseHas('sales_orders', ['id' => $order['id'], 'payment_status' => 'paid', 'method' => 'qris_static', 'stock_pending' => false]);
    expect(DB::table('cashflow_entries')->where('order_id', $order['id'])->count())->toBe(1);
});

test('sandbox billing never contributes to real platform revenue or contacts providers', function () {
    Http::fake();
    Storage::fake('local');
    $this->actingAs($this->platform);
    $this->postJson('/api/v1/platform/sandbox', [], $this->headers)->assertOk();
    $this->postJson('/api/v1/platform/sandbox/enter', [], $this->headers)->assertOk();
    $before = DB::table('platform_subscription_events')->count();
    $invoice = $this->postJson('/api/v1/billing/invoices', ['plan_id' => saasPlan('pro')->id, 'request_key' => str_repeat('9', 32)], $this->headers)->assertOk()->json();
    $this->postJson('/api/v1/platform/sandbox/simulate', ['action' => 'payment_success', 'payment_id' => $invoice['id']], $this->headers)->assertOk();
    expect(DB::table('platform_subscription_events')->count())->toBe($before);
    $this->getJson('/api/v1/platform/dashboard', $this->headers)->assertOk()->assertJsonPath('revenue_minor', 0);
    Http::assertNothingSent();
});

test('AI tenant override aggregates calls across stores and cannot be changed by owner', function () {
    config(['ai.enabled' => true, 'ai.api_key' => 'fixture-ai', 'ai.base_url' => 'https://fixture.example/v1']);
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['subscription_plan_id' => saasPlan('pro')->id, 'status' => 'active', 'ends_at' => now()->addDays(30)]);
    $body = ['enabled' => true, 'waiter_enabled' => true, 'translations_enabled' => true, 'daily_limit' => 1];
    $this->putJson('/api/v1/platform/ai-tenants/'.$this->tenant, $body, $this->headers)->assertForbidden();
    $this->actingAs($this->platform);
    $this->putJson('/api/v1/platform/ai-tenants/'.$this->tenant, $body, $this->headers)->assertOk();
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['reply' => 'Fixture AI', 'product_ids' => []])]]]])]);
    $shops = DB::table('merchants')->where('tenant_id', $this->tenant)->orderBy('id')->pluck('id');
    foreach ($shops as $index => $shop) {
        app(UniversalMenu::class)->ensure($shop);
        $link = DB::table('public_menu_links')->where('merchant_id', $shop)->where('default_slot', 1)->first();
        $token = Crypt::decryptString($link->token_ciphertext);
        $response = $this->postJson('/api/v1/menu/'.$token.'/ai/waiter', ['message' => 'Rekomendasi menu'], $this->headers);
        if ($index === 0) {
            $response->assertOk();
        } else {
            $response->assertStatus(429);
        }
    }Http::assertSentCount(1);
});

test('maintenance blocks customer token checkout while public reads remain available', function () {
    app(UniversalMenu::class)->ensure($this->shop);
    $link = DB::table('public_menu_links')->where('merchant_id', $this->shop)->where('default_slot', 1)->first();
    $token = Crypt::decryptString($link->token_ciphertext);
    app(PlatformSettings::class)->set('maintenance', ['enabled' => true, 'title' => 'Pemeliharaan', 'message' => 'Transaksi baru ditunda', 'starts_at' => null, 'ends_at' => null]);
    $this->postJson('/api/v1/menu/'.$token.'/checkout', [], $this->headers)->assertStatus(503)->assertJsonPath('code', 'PLATFORM_MAINTENANCE');
    $this->getJson('/api/v1/menu/'.$token, $this->headers)->assertOk();
    expect(DB::table('sales_orders')->count())->toBe(0);
});

test('refund webhook verifies provider data and records its status without initiating transfers', function () {
    saasGateway();
    $id = (string) Str::uuid();
    $refund = 'rfd-'.Str::uuid();
    DB::table('gateway_payments')->insert(['id' => $id, 'tenant_id' => $this->tenant, 'plan_id' => saasPlan('starter')->id, 'business_id' => 'master-fixture', 'provider_id' => 'ps-refund', 'request_key' => str_repeat('f', 32), 'request_hash' => str_repeat('a', 64), 'purpose' => 'subscription', 'status' => 'paid', 'amount_minor' => 9900000, 'snapshot' => json_encode(['provider_payment_id' => 'py-fixture']), 'created_at' => now(), 'updated_at' => now()]);
    Http::fake(['*/v3/refunds/*' => Http::response(['refund_id' => $refund, 'payment_id' => 'py-fixture', 'business_id' => 'master-fixture', 'currency' => 'IDR', 'amount' => 99000, 'status' => 'SUCCEEDED'])]);
    $body = ['event' => 'refund.succeeded', 'business_id' => 'master-fixture', 'data' => ['refund_id' => $refund, 'payment_id' => 'py-fixture']];
    foreach ([1, 2] as $attempt) {
        $this->postJson('/api/v1/gateway/webhook', $body, ['x-callback-token' => 'fixture-callback'])->assertOk();
    }$this->assertDatabaseHas('gateway_payments', ['id' => $id, 'status' => 'refunded']);
    expect(DB::table('platform_audits')->where('action', 'gateway.refund_status')->count())->toBe(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->hasHeader('api-version', '2024-11-11'));
});

test('calendar renewal webhooks preserve January billing anchor through leap February', function () {
    saasGateway();
    $this->travelTo(Carbon::parse('2028-01-31 05:00:00', 'UTC'));
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['status' => 'inactive', 'ends_at' => null, 'billing_anchor' => null]);
    Http::fake(['*/sessions' => Http::sequence()->push(['payment_session_id' => 'ps-calendar-1', 'payment_link_url' => 'https://checkout.xendit.co/fixture'])->push(['payment_session_id' => 'ps-calendar-2', 'payment_link_url' => 'https://checkout.xendit.co/fixture'])]);
    $plan = saasPlan('pro');
    $first = $this->postJson('/api/v1/billing/invoices', ['plan_id' => $plan->id, 'request_key' => str_repeat('c', 32)], $this->headers)->assertOk()->json('id');
    app(GatewayPayments::class)->apply(DB::table('gateway_payments')->find($first), ['status' => 'COMPLETED']);
    expect(DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->value('ends_at'))->toBe('2028-02-29 05:00:00');
    $this->travelTo(Carbon::parse('2028-02-20 05:00:00', 'UTC'));
    $next = $this->postJson('/api/v1/billing/invoices', ['plan_id' => $plan->id, 'request_key' => str_repeat('d', 32)], $this->headers)->assertOk()->json('id');
    app(GatewayPayments::class)->apply(DB::table('gateway_payments')->find($next), ['status' => 'COMPLETED']);
    app(GatewayPayments::class)->apply(DB::table('gateway_payments')->find($next), ['status' => 'COMPLETED']);
    expect(DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->value('ends_at'))->toBe('2028-03-31 05:00:00');
});

test('the store catalog excludes legacy packages without rewriting their historical subscription', function () {
    $legacy = DB::table('subscription_plans')->where('period_unit', 'day')->firstOrFail();
    $snapshot = (array) $legacy;
    $tenant = DB::table('tenants')->value('id');
    DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->update(['subscription_plan_id' => $legacy->id]);
    StorePlanCatalog::prepareDefault();
    StorePlanCatalog::prepareDefault();
    $available = StorePlanCatalog::query()->get();
    expect($available->count())->toBeGreaterThan(0);
    expect($available->every(fn ($p) => $p->period_unit === 'month' && (int) $p->merchant_limit === 1))->toBeTrue();
    expect($available->pluck('id')->contains($legacy->id))->toBeFalse();
    expect(DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->value('subscription_plan_id'))->toBe($legacy->id);
    expect(DB::table('subscription_plans')->where('id', $legacy->id)->value('billing_days'))->toBe($snapshot['billing_days']);
    expect(DB::table('subscription_plans')->where('is_default', true)->count())->toBe(1);
});

test('Xendit v3 test subaccounts use required test identity and never send email invitations', function () {
    saasGateway();
    config(['gateway.mode' => 'test']);
    Http::fake(['*/v3/accounts' => Http::response(['id' => 'account-test-fixture', 'status' => 'LIVE'], 201)]);
    $this->postJson('/api/v1/billing/account', ['entity_type' => 'INDIVIDUAL', 'consent' => true], $this->headers)->assertOk()->assertJsonPath('status', 'LIVE');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.xendit.co/v3/accounts'
        && $request['identity']['entity_type'] === 'CORPORATION'
        && $request['identity']['country_of_incorporation'] === 'ID'
        && $request['configuration']['users']['send_email_invite'] === false
        && $request['configuration']['webhooks']['recipient'] === 'MASTER_ACCOUNT');
    $this->postJson('/api/v1/billing/account', ['entity_type' => 'CORPORATION', 'consent' => true], $this->headers)->assertOk()->assertJsonPath('business_id', 'account-test-fixture');
    Http::assertSentCount(1);
});

test('Xendit test checkout links are allowed only for the verified development shortlink host', function () {
    config(['gateway.mode' => 'test']);
    $client = app(Xendit::class);
    expect($client->checkoutUrl('https://dev.xen.to/test-fixture'))->toBe('https://dev.xen.to/test-fixture');
    expect($client->checkoutUrl('https://checkout-staging.xendit.co/sessions/fixture'))->toBe('https://checkout-staging.xendit.co/sessions/fixture');
    expect(fn () => $client->checkoutUrl('https://dev.xen.to.attacker.invalid/session'))->toThrow(HttpException::class);
    expect(fn () => $client->checkoutUrl('http://dev.xen.to/session'))->toThrow(HttpException::class);
    config(['gateway.mode' => 'live']);
    expect(fn () => $client->checkoutUrl('https://dev.xen.to/test-fixture'))->toThrow(HttpException::class);
});

test('public payment information is readable without authentication', function () {
    auth()->logout();
    foreach (['faq','refund','syarat-ketentuan','kontak'] as $slug) {
        $this->get('/'.$slug)->assertOk()->assertSee('admin@akbararkana.com');
        $this->get('/')->assertSee('href="/'.$slug.'"',false);
    }
});

test('ipaymu sandbox binds callbacks to the invoice and verifies settlement only once', function (bool $orderPayment) {
    config(['ipaymu.enabled'=>true,'ipaymu.va'=>'test-va','ipaymu.key'=>'SANDBOX-fixture','gateway.mode'=>'test']);
    $amount=$orderPayment ? 100 : 99000;
    $ref=null;
    $state=0;
    $paid=false;
    Http::fake(function ($r) use (&$ref,&$state,&$amount,$orderPayment,&$paid) {
        expect($r->url())->toStartWith('https://sandbox.ipaymu.com/api/v2/');
        if (str_ends_with($r->url(),'/transaction')) {
            $data=['TransactionId'=>123,'SessionId'=>'fixture-session','ReferenceId'=>$ref,'SubTotal'=>$amount,'Status'=>$state,'PaymentMethod'=>'qris'];
            if ($state===7) {
                $data['PaymentMethod']='va';
                $data['PaidStatus']=$paid ? 'paid' : 'pending';
                $data['SuccessDate']=now()->toDateTimeString();
            }
        } else {
            $ref=$r['referenceId'];
            if ($orderPayment) {
                expect($r['paymentMethod'])->toBe('qris');
                $data=['SessionId'=>'fixture-session','TransactionId'=>123,'ReferenceId'=>$ref,'Via'=>'QRIS','SubTotal'=>$amount,'QrString'=>'000201-test'];
            } else {
                expect(isset($r['paymentMethod']))->toBeFalse();
                $data=['SessionID'=>'fixture-session','Url'=>'https://sandbox-payment.ipaymu.com/checkout'];
            }
        }
        return Http::response(['Status'=>200,'Data'=>$data]);
    });
    if ($orderPayment) {
    DB::table('merchants')->where('id', $this->shop)->update(['qris_mode' => 'gateway']);
    $catalog = '/api/v1/catalog/'.$this->shop;
    $cat = $this->postJson($catalog.'/categories', ['name' => 'Gateway fixture', 'parent_id' => null], $this->headers)->assertCreated()->json('id');
    $product = $this->postJson($catalog.'/products', ['configuration' => noPackagingFixture(), 'name' => 'Gateway menu', 'sku' => 'GATEWAY-FIXTURE', 'category_id' => $cat, 'selling_price' => '100', 'type' => 'retail', 'opening_stock' => 10, 'is_active' => true], $this->headers)->assertCreated()->json('id');
    $link = $this->postJson('/api/v1/menu-links/'.$this->shop, ['label' => 'Gateway fixture'], $this->headers)->assertCreated()->json('url');
    $token = basename($link);
    $order = $this->postJson('/api/v1/menu/'.$token.'/checkout', ['request_id' => str_repeat('a', 32), 'customer_name' => 'Fixture', 'fulfillment' => 'takeaway', 'items' => [['product_id' => $product, 'quantity' => 1, 'addon_ids' => []]], 'expected_total_minor' => 10000], $this->headers)->assertCreated()->json();
    $tracking = basename($order['tracking_url']);

        $this->postJson('/api/v1/gateway/orders/'.$tracking,['request_key'=>str_repeat('c',32)],$this->headers)->assertOk()->assertJsonPath('status','pending');
    } else {
        $this->postJson('/api/v1/billing/invoices',['plan_id'=>saasPlan('starter')->id,'request_key'=>str_repeat('a',32)],$this->headers)->assertOk()->assertJsonPath('status','pending');
    }
    if ($orderPayment) $this->get('/api/v1/gateway/qr/'.$ref)->assertOk()->assertSee('<svg',false);
    $path='/api/v1/gateway/ipaymu';
    $body=['payment_no'=>'','reference_id'=>$ref,'sid'=>'fixture-session','status_code'=>1,'trx_id'=>123];
    $this->postJson($path,$body)->assertUnauthorized();
    $body['signature']=hash_hmac('sha256',json_encode($body),'test-va');
    $this->postJson($path,$body)->assertOk();
    $this->assertDatabaseHas('gateway_payments',['id'=>$ref,'status'=>'pending']);
    $state=1;
    if (!$orderPayment) {
        $state=7;
        $this->postJson($path,$body)->assertOk();
        $this->assertDatabaseHas('gateway_payments',['id'=>$ref,'status'=>'pending']);
        $paid=true;
    }
    $amount++;
    $this->postJson($path,$body)->assertUnprocessable();
    $amount--;
    $this->postJson($path,$body)->assertOk();
    $this->postJson($path,$body)->assertOk();
    $this->assertDatabaseHas('gateway_payments',['id'=>$ref,'status'=>'paid']);
    if ($orderPayment) {
        $this->assertDatabaseHas('sales_orders',['id'=>$order['id'],'status'=>'awaiting_verification','stock_pending'=>true]);
    } else {
        expect(DB::table('platform_subscription_events')->where('reference','IPAYMU-'.$ref)->count())->toBe(1);
    }
})->with([true,false]);
