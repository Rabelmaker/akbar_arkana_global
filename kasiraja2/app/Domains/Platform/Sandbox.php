<?php

namespace App\Domains\Platform;

use App\Domains\Operations\StockReservations;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Tenancy\CreateMerchant;
use Database\Seeders\KasirAjaSandboxSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Sandbox
{
    private function authorize(Request $r): void
    {
        abort_unless($r->user() && ($r->user()->is_platform_admin || $r->user()->account_type === 'marketing'), 403);
    }
    private function tenant(Request $r): ?object
    {
        $this->authorize($r);

        return DB::table('tenants')->where('owner_id', $r->user()->id)->where('is_sandbox', true)->whereExists(fn ($q) => $q->selectRaw('1')->from('merchants')->whereColumn('merchants.tenant_id', 'tenants.id')->whereNull('merchants.archived_at'))->orderByDesc('id')->first();
    }

    public function show(Request $r)
    {
        $tenant = $this->tenant($r);

        return response()->json(['tenant' => $tenant, 'merchant' => $tenant ? DB::table('merchants')->where('tenant_id', $tenant->id)->whereNull('archived_at')->first() : null, 'plans' => \App\Domains\Subscription\StorePlanCatalog::query()->get()]);
    }

    public function create(Request $r)
    {
        $this->authorize($r);

        return DB::transaction(function () use ($r) {
            DB::table('users')->where('id', $r->user()->id)->lockForUpdate()->first();
            if ($this->tenant($r)) {
                return $this->show($r);
            }$tenant = DB::table('tenants')->insertGetId(['owner_id' => $r->user()->id, 'name' => 'Sandbox · '.$r->user()->name, 'locale' => 'id', 'is_sandbox' => true, 'created_at' => now(), 'updated_at' => now()]);
            $merchant = app(CreateMerchant::class)->forOwner($r->user(), $tenant, 'Toko Sandbox', 'Asia/Jakarta');
            $plan = \App\Domains\Subscription\StorePlanCatalog::query()->where('code', 'pro')->firstOrFail();
            DB::table('tenant_subscriptions')->insert(['tenant_id' => $tenant, 'subscription_plan_id' => $plan->id, 'status' => 'active', 'ends_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            $r->session()->forget('sandbox_maintenance');
            $r->session()->put('merchant_id', $merchant);
            app(UniversalMenu::class)->ensure($merchant);
            app(KasirAjaSandboxSeeder::class)->populate($r, $tenant, $merchant);
            app(PlatformSettings::class)->audit($r->user()->id, 'sandbox.created', ['tenant_id' => $tenant]);

            return $this->show($r);
        });
    }

    public function enter(Request $r)
    {
        $tenant = $this->tenant($r);
        abort_unless($tenant, 404);
        $merchant = DB::table('merchants')->where('tenant_id', $tenant->id)->whereNull('archived_at')->firstOrFail();
        $r->session()->put('merchant_id', $merchant->id);

        return response()->json(['path' => '/dashboard']);
    }

    public function reset(Request $r)
    {
        $r->validate(['confirmation' => 'required|in:RESET SANDBOX']);

        return DB::transaction(function () use ($r) {
            $t = $this->tenant($r);
            abort_unless($t, 404);
            DB::table('tenants')->where('id', $t->id)->where('is_sandbox', true)->lockForUpdate()->firstOrFail();
            $ids = DB::table('merchants')->where('tenant_id', $t->id)->pluck('id');
            DB::table('public_menu_links')->whereIn('merchant_id', $ids)->update(['revoked_at' => now()]);
            DB::table('merchants')->where('tenant_id', $t->id)->update(['archived_at' => now()]);
            app(PlatformSettings::class)->audit($r->user()->id, 'sandbox.reset', ['archived_tenant_id' => $t->id]);

            return $this->create($r);
        });
    }

    public function simulate(Request $r)
    {
        $t = $this->tenant($r);
        abort_unless($t, 404);
        $d = $r->validate(['action' => 'required|in:payment_success,payment_failed,payment_expired,plan,maintenance', 'payment_id' => 'nullable|uuid', 'plan_id' => 'nullable|integer', 'enabled' => 'nullable|boolean']);
        if ($d['action'] === 'plan') {
            $plan = \App\Domains\Subscription\StorePlanCatalog::query()->where('id', $d['plan_id'] ?? 0)->firstOrFail();
            DB::table('tenant_subscriptions')->where('tenant_id', $t->id)->update(['subscription_plan_id' => $plan->id, 'status' => 'active', 'ends_at' => now()->addDays(30), 'updated_at' => now()]);
        } elseif ($d['action'] === 'maintenance') {
            $r->session()->put('sandbox_maintenance', (bool) ($d['enabled'] ?? false));
        } else {
            $p = DB::table('gateway_payments')->where('tenant_id', $t->id)->where('id', $d['payment_id'] ?? '')->firstOrFail();
            if ($d['action'] === 'payment_success') {
                app(GatewayPayments::class)->apply($p, ['status' => 'COMPLETED']);
            } else {
                DB::transaction(function () use ($p, $d) {
                    DB::table('tenants')->where('id', $p->tenant_id)->lockForUpdate()->firstOrFail();
                    $payment = DB::table('gateway_payments')->where('id', $p->id)->lockForUpdate()->firstOrFail();
                    if (in_array($payment->status, ['paid', 'review', 'refunded', 'partial_refund'])) {
                        return;
                    }
                    DB::table('gateway_payments')->where('id', $p->id)->update(['status' => $d['action'] === 'payment_failed' ? 'failed' : 'expired', 'updated_at' => now()]);
                    if ($payment->order_id) {
                        DB::table('sales_orders')->where('id', $payment->order_id)->where('payment_status', 'pending')->update(['hold_locked' => false]);
                        app(StockReservations::class)->expire($payment->order_id);
                    }
                });
            }
        }app(PlatformSettings::class)->audit($r->user()->id, 'sandbox.simulated', ['tenant_id' => $t->id, ...$d]);

        return $this->show($r);
    }
}
