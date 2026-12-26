<?php

namespace App\Domains\Platform;

use App\Domains\Operations\CashAmounts;
use App\Domains\Subscription\StorePlanCatalog;
use App\Domains\Subscription\SubscriptionPeriod;
use App\Domains\Subscription\TenantEntitlements;
use App\Domains\Tenancy\MerchantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Billing
{
    public function tenant(Request $r): object
    {
        $active = app(MerchantContext::class)->active($r);
        abort_unless($active, 404);
        $t = DB::table('tenants')->where('id', $active->tenant_id)->where('owner_id', $r->user()->id)->firstOrFail();

        return $t;
    }

    public function show(Request $r)
    {
        $t = $this->tenant($r);

        return response()->json(['tenant_id' => $t->id, 'sandbox' => (bool) $t->is_sandbox, 'entitlements' => app(TenantEntitlements::class)->overview($t->id), 'plans' => StorePlanCatalog::query()->orderBy('price_minor')->get(), 'account' => DB::table('gateway_accounts')->where('tenant_id', $t->id)->first(), 'payments' => DB::table('gateway_payments')->where('tenant_id', $t->id)->orderByDesc('created_at')->limit(30)->get(), 'gateway_ready' => IPaymu::ready() || app(Xendit::class)->ready(), 'ipaymu' => IPaymu::ready(), 'mode' => config('gateway.mode')]);
    }

    public function buy(Request $r)
    {
        $t = $this->tenant($r);
        abort_unless($t->is_sandbox || IPaymu::ready() || app(Xendit::class)->ready(), 503, 'Gateway belum dikonfigurasi.');
        $d = $r->validate(['plan_id' => 'required|integer', 'request_key' => ['required', CashAmounts::REQUEST_KEY]]);

        return DB::transaction(function () use ($r, $t, $d) {
            DB::table('tenants')->where('id', $t->id)->lockForUpdate()->first();
            $plan = StorePlanCatalog::query()->where('id', $d['plan_id'])->firstOrFail();
            $sub = DB::table('tenant_subscriptions')->where('tenant_id', $t->id)->first();
            $old = $sub ? DB::table('subscription_plans')->find($sub->subscription_plan_id) : null;
            $hash = hash('sha256', json_encode($d));
            $existing = DB::table('gateway_payments')->where('tenant_id', $t->id)->where('request_key', $d['request_key'])->first();
            if ($existing) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci pembayaran sudah digunakan.');

                return app(GatewayPayments::class)->start($existing);
            }
            $pending = DB::table('gateway_payments')->where('tenant_id', $t->id)->where('purpose', 'subscription')->whereIn('status', ['created', 'pending'])->first();
            if ($pending) {
                abort_unless($pending->plan_id === $plan->id, 409, 'Selesaikan atau tunggu kedaluwarsa tagihan sebelumnya sebelum mengganti paket.');

                return app(GatewayPayments::class)->start($pending);
            }
            $active = $sub && $sub->status === 'active' && $sub->ends_at && now()->lt($sub->ends_at);
            if ($active && $old->price_minor > $plan->price_minor) {
                DB::table('tenant_subscriptions')->where('tenant_id', $t->id)->update(['next_plan_id' => $plan->id, 'updated_at' => now()]);
                app(PlatformSettings::class)->audit($r->user()->id, 'subscription.downgrade_scheduled', ['tenant_id' => $t->id, 'plan_id' => $plan->id]);

                return response()->json(['message' => 'Downgrade dijadwalkan pada akhir periode. Data tetap tersimpan.', 'scheduled' => true]);
            }
            $kind = 'renew';
            $amount = (int) $plan->price_minor;
            $timezone = DB::table('merchants')->where('tenant_id', $t->id)->value('timezone') ?? 'Asia/Jakarta';
            $start = $active ? CarbonImmutable::parse($sub->ends_at, 'UTC')->setTimezone($timezone) : CarbonImmutable::now($timezone);
            $end = SubscriptionPeriod::end($start, 1, $plan->period_unit ?? 'day', $plan->billing_days, $sub?->billing_anchor);
            if ($active && $old->id !== $plan->id) {
                $kind = 'upgrade';
                $seconds = max(0, (int) now()->diffInSeconds($sub->ends_at, false));
                $difference = max(0, (int) $plan->price_minor - (int) $old->price_minor);
                $denominator = ($old->period_unit === 'month' ? max(1, (int) Carbon::parse($sub->ends_at)->subMonthNoOverflow()->diffInSeconds($sub->ends_at)) : $old->billing_days * 86400) * 100;
                $amount = intdiv($difference * $seconds + intdiv($denominator, 2), $denominator) * 100;
                $end = CarbonImmutable::parse($sub->ends_at);
            }
            $id = (string) Str::uuid();
            $snapshot = ['unit_price_minor' => $plan->price_minor, 'kind' => $kind, 'before_plan_id' => $sub?->subscription_plan_id, 'before_ends_at' => $sub?->ends_at, 'ends_at' => $end->copy()->utc()->toDateTimeString(), 'plan_name' => $plan->name, 'timezone' => $timezone, 'period_unit' => $plan->period_unit ?? 'day', 'billing_anchor' => $sub?->billing_anchor ?? $start->day, 'billing_days' => $plan->billing_days, 'actor_id' => $r->user()->id, 'actor_name' => $r->user()->name];
            DB::table('gateway_payments')->insert(['id' => $id, 'tenant_id' => $t->id, 'plan_id' => $plan->id, 'business_id' => IPaymu::ready() ? IPaymu::ACCOUNT : (config('gateway.business_id') ?: 'unconfigured'), 'request_key' => $d['request_key'], 'request_hash' => $hash, 'purpose' => 'subscription', 'status' => 'created', 'amount_minor' => $amount, 'snapshot' => json_encode($snapshot), 'created_at' => now(), 'updated_at' => now()]);

            return app(GatewayPayments::class)->start(DB::table('gateway_payments')->find($id));
        });
    }

    public function requestRenewal(Request $r)
    {
        $t = $this->tenant($r);
        $d = $r->validate(['plan_id' => 'required|integer', 'request_key' => ['required', CashAmounts::REQUEST_KEY]]);

        return DB::transaction(function () use ($r, $t, $d) {
            DB::table('tenants')->where('id', $t->id)->lockForUpdate()->firstOrFail();
            $plan = StorePlanCatalog::query()->where('id', $d['plan_id'])->firstOrFail();
            $existing = DB::table('platform_audits')->where('user_id', $r->user()->id)
                ->where('action', 'subscription.renewal_requested')->where('details->request_key', $d['request_key'])->first();
            if ($existing) {
                $details = json_decode($existing->details, true);
                abort_unless((int) $details['tenant_id'] === (int) $t->id && (int) $details['plan_id'] === (int) $plan->id, 409, 'Kunci permintaan sudah digunakan.');
            } else {
                app(PlatformSettings::class)->audit($r->user()->id, 'subscription.renewal_requested', [
                    'tenant_id' => $t->id, 'tenant_name' => $t->name, 'plan_id' => $plan->id, 'plan_name' => $plan->name,
                    'amount_minor' => $plan->price_minor, 'period_unit' => $plan->period_unit, 'periods' => 1,
                    'request_key' => $d['request_key'], 'payment_verified' => false,
                ]);
            }

            return response()->json(['requested' => true, 'message' => 'Permintaan perpanjangan tercatat untuk Super Admin. Masa aktif berubah setelah pembayaran diverifikasi melalui Langganan toko.']);
        });
    }

    public function connect(Request $r)
    {
        $t = $this->tenant($r);
        abort_if($t->is_sandbox, 409, 'Sandbox menggunakan simulasi akun.');
        $d = $r->validate(['entity_type' => 'required|in:INDIVIDUAL,CORPORATION,SOLE_PROPRIETORSHIP,PARTNERSHIP,NON_PROFIT,COOPERATIVE', 'consent' => 'required|accepted']);

        return DB::transaction(function () use ($r, $t, $d) {
            DB::table('tenants')->where('id', $t->id)->lockForUpdate()->first();
            $old = DB::table('gateway_accounts')->where('tenant_id', $t->id)->first();
            if ($old?->business_id) {
                return response()->json($old);
            }
            $result = app(Xendit::class)->request('POST', '/v3/accounts', ['name' => $t->name, 'email' => $r->user()->email, 'identity' => ['country_of_incorporation' => 'ID', 'entity_type' => config('gateway.mode') === 'test' ? 'CORPORATION' : $d['entity_type']], 'configuration' => ['users' => ['send_email_invite' => config('gateway.mode') === 'live'], 'webhooks' => ['recipient' => 'MASTER_ACCOUNT']]], null, 'tenant-'.$t->id);
            abort_unless(is_string($result['id'] ?? null), 502, 'Respons akun pembayaran tidak valid.');
            DB::table('gateway_accounts')->updateOrInsert(['tenant_id' => $t->id], ['business_id' => $result['id'], 'status' => $result['status'] ?? 'REGISTERED', 'onboarding_url' => 'https://dashboard.xendit.co', 'channels' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
            app(PlatformSettings::class)->audit($r->user()->id, 'gateway.account_created', ['tenant_id' => $t->id]);

            return response()->json(DB::table('gateway_accounts')->where('tenant_id', $t->id)->first());
        });
    }

    public function refreshAccount(Request $r)
    {
        $t = $this->tenant($r);
        if ($t->is_sandbox) {
            return $this->show($r);
        }
        $account = DB::table('gateway_accounts')->where('tenant_id', $t->id)->firstOrFail();
        $data = app(Xendit::class)->request('GET', '/v3/accounts/'.rawurlencode($account->business_id));
        DB::table('gateway_accounts')->where('tenant_id', $t->id)->update(['status' => $data['status'] ?? $account->status, 'updated_at' => now()]);

        return $this->show($r);
    }

    public function reconcile(Request $r, string $payment)
    {
        $p = DB::table('gateway_payments')->find($payment);
        abort_unless($p, 404);
        if (! $r->user()->is_platform_admin) {
            $t = $this->tenant($r);
            abort_unless($p->tenant_id === $t->id, 404);
        }

        return $p->provider_id ? app(GatewayPayments::class)->reconcile($p) : app(GatewayPayments::class)->start($p);
    }

    public function payments(Request $r)
    {
        app(PlatformSettings::class)->authorize($r);

        return DB::table('gateway_payments as p')->join('tenants as t', 't.id', '=', 'p.tenant_id')->where('t.is_sandbox', false)->select('p.*', 't.name as tenant_name')->when($r->query('q'), fn ($q, $search) => $q->where(fn ($q) => $q->where('t.name', 'like', '%'.mb_substr($search, 0, 100).'%')->orWhere('p.id', $search)))->when($r->query('status'), fn ($q, $s) => $q->whereIn('p.status', match ($s) {
            'pending_group' => ['created', 'pending'], 'failed_group' => ['failed', 'expired'], default => [$s]
        }))->orderByDesc('p.created_at')->paginate(20);
    }
}
