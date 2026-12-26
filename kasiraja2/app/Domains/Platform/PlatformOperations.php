<?php

namespace App\Domains\Platform;

use App\Models\User;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlatformOperations
{
    public function __construct(private PlatformSettings $settings) {}

    public function profile(Request $r, int $tenant)
    {
        $this->settings->authorize($r);
        $record = DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')
            ->where('t.id', $tenant)->where('t.is_sandbox', false)
            ->first(['t.name', 't.id', 'u.id as owner_id', 'u.name as owner', 'u.email', 't.created_at']) ?? abort(404);
        $stores = DB::table('merchants')->where('tenant_id', $tenant)->get(['id', 'name', 'timezone', 'archived_at']);
        $members = DB::table('merchant_memberships as mm')->join('users as u', 'u.id', '=', 'mm.user_id')
            ->where('mm.tenant_id', $tenant)->whereIn('mm.merchant_id', $stores->pluck('id'))
            ->select('u.id', 'u.name', 'u.email', 'u.suspended_at', 'u.deleted_at', 'mm.merchant_id', 'u.assigned_merchant_id')->orderBy('u.name')->paginate(15);

        return [
            'tenant' => $record, 'stores' => $stores, 'members' => $members,
            'roles' => DB::table('roles')->whereIn('merchant_id', $stores->pluck('id'))->where('name', '!=', 'admin')->get(['id', 'name']),
            'suspended' => Schema::hasColumn('tenants', 'suspended_at') && DB::table('tenants')->where('id', $tenant)->value('suspended_at') !== null,
            'subscription' => DB::table('tenant_subscriptions as s')->join('subscription_plans as p', 'p.id', '=', 's.subscription_plan_id')
                ->where('s.tenant_id', $tenant)->first(['p.name', 'p.user_limit', 'p.product_limit', 's.ends_at', 's.status']),
            'products' => DB::table('products')->where('tenant_id', $tenant)->whereNull('deleted_at')->count(),
            'ai' => DB::table('ai_calls')->whereIn('merchant_id', $stores->pluck('id'))->where('created_at', '>=', now()->subDays(30))->count(),
            'payments' => DB::table('platform_subscription_events')->where('tenant_id', $tenant)->orderByDesc('id')->limit(20)->get(['kind', 'amount_minor', 'created_at', 'actor_name']),
            'activity' => DB::table('platform_management_events')->whereIn('merchant_id', $stores->pluck('id'))->orderByDesc('id')->limit(20)->get(['merchant_id', 'action', 'created_at']),
        ];
    }

    public function suspend(Request $r, int $tenant)
    {
        $this->settings->authorize($r);
        $d = $r->validate(['suspended' => 'required|boolean', 'reason' => 'required|string|max:300', 'password' => 'required|current_password']);
        abort_unless(Schema::hasColumn('tenants', 'suspended_at'), 503, 'Migrasi platform belum diterapkan.');

        return DB::transaction(function () use ($r, $tenant, $d) {
            $record = DB::table('tenants')->where('id', $tenant)->where('is_sandbox', false)->lockForUpdate()->firstOrFail();
            abort_if(($record->suspended_at !== null) === (bool) $d['suspended'], 409, 'Status telah berubah.');
            DB::table('tenants')->where('id', $tenant)->update(['suspended_at' => $d['suspended'] ? now() : null]);
            $this->settings->audit($r->user()->id, $d['suspended'] ? 'tenant.suspended' : 'tenant.resumed', ['tenant_id' => $tenant, 'reason' => $d['reason']]);

            return ['suspended' => (bool) $d['suspended']];
        });
    }

    public function health(Request $r)
    {
        $this->settings->authorize($r);
        $start = hrtime(true);
        DB::select('select 1');
        $ms = round((hrtime(true) - $start) / 1e6, 2);
        $free = @disk_free_space(storage_path());
        $beats = [];
        foreach (['scheduler', 'worker'] as $key) {
            $stamp = cache()->get('platform.'.$key);
            $beats[$key] = $stamp ? Carbon::createFromTimestamp($stamp)->toIso8601String() : null;
        }

        return [
            'database_ms' => $ms, 'beats' => $beats,
            'queue' => config('queue.default'),
            'waiting' => config('queue.default') === 'database' && Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
            'failed' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
            'free_gb' => $free === false ? null : round($free / 1073741824, 1),
            'writable' => is_writable(storage_path()),
            'mail' => config('mail.default'), 'broadcast' => config('broadcasting.default'),
            'mfa_required' => false,
            'geoip_extension' => function_exists('geoip_record_by_name'),
            'legacy_plans' => DB::table('subscription_plans')->where('merchant_limit', '>', 1)->count(),
            'gateway' => IPaymu::ready() || app(Xendit::class)->ready(), 'mode' => config('gateway.mode'),
            'ai_errors' => DB::table('ai_calls')->where('created_at', '>=', now()->subDay())->where('status', 'error')->count(),
        ];
    }

    public function sessions(Request $r)
    {
        $this->settings->authorize($r);
        if (config('session.driver') !== 'database') {
            return ['available' => false];
        }

        return DB::table(config('session.table', 'sessions').' as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->select('u.name', 'u.id', 'u.email', 'u.is_platform_admin')
            ->selectRaw('count(*) as total, max(s.last_activity) as last_seen')
            ->groupBy('u.name', 'u.id', 'u.email', 'u.is_platform_admin')->orderByDesc('last_seen')
            ->paginate(20)->through(fn ($row) => [...(array) $row, 'can_revoke' => ! $row->is_platform_admin && $row->id != $r->user()->id]);
    }

    public function revoke(Request $r)
    {
        $this->settings->authorize($r);
        $d = $r->validate(['user_id' => 'required|integer', 'reason' => 'required|string|max:300', 'password' => 'required|current_password']);
        abort_unless(config('session.driver') === 'database', 409);

        return DB::transaction(function () use ($r, $d) {
            $target = User::whereKey($d['user_id'])->lockForUpdate()->firstOrFail();
            abort_if($target->is_platform_admin || $target->is($r->user()), 403);
            $count = DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
            $target->setRememberToken(null);
            $target->save();
            $this->settings->audit($r->user()->id, 'sessions.revoked', ['user_id' => $target->id, 'reason' => $d['reason'], 'count' => $count]);

            return ['count' => $count];
        });
    }

    private function memberships()
    {
        return DB::table('merchant_memberships as mm')->join('merchants as m', 'm.id', '=', 'mm.merchant_id')
            ->join('tenants as t', 't.id', '=', 'm.tenant_id')->whereNull('m.archived_at')->where('t.is_sandbox', false);
    }

    public function accounts(Request $r)
    {
        $this->settings->authorize($r);
        $d = $r->validate(['q' => 'nullable|string|max:120', 'conflicts' => 'boolean']);
        $ids = $this->memberships()->select('mm.user_id')->groupBy('mm.user_id');
        if ($r->boolean('conflicts')) {
            $ids->havingRaw('count(distinct mm.merchant_id)>1');
        }
        $users = DB::table('users')->where('is_platform_admin', false)->whereIn('id', $ids)
            ->when($d['q'] ?? null, fn ($q, $term) => $q->where(fn ($s) => $s->where('name', 'like', "%$term%")->orWhere('email', 'like', "%$term%")))
            ->select('id', 'name', 'email', 'assigned_merchant_id')->orderBy('id')->paginate(PageSize::get());
        $shops = $this->memberships()->whereIn('mm.user_id', $users->pluck('id'))->get(['mm.user_id', 'm.id', 'm.name', 't.owner_id'])->groupBy('user_id');

        return $users->through(fn ($u) => [...(array) $u, 'shops' => $shops->get($u->id, [])]);
    }

    public function assign(Request $r)
    {
        $this->settings->authorize($r);
        $d = $r->validate(['user_id' => 'required|integer', 'merchant_id' => 'required|integer', 'previous' => 'present|nullable|integer', 'reason' => 'required|string|max:300', 'password' => 'required|current_password']);

        return DB::transaction(function () use ($r, $d) {
            $user = User::whereKey($d['user_id'])->lockForUpdate()->firstOrFail();
            abort_if($user->is_platform_admin, 403);
            abort_unless((int) $user->assigned_merchant_id === (int) $d['previous'], 409, 'Penugasan telah berubah.');
            $shops = $this->memberships()->where('mm.user_id', $user->id)->orderBy('m.id')->lockForUpdate()->get(['m.id', 't.owner_id']);
            abort_unless($shops->contains('id', $d['merchant_id']), 422);
            foreach ($shops as $shop) {
                if ($shop->id == $d['merchant_id']) {
                    continue;
                }
                $replacement = DB::table('merchant_memberships as mm')->join('users as u', 'u.id', '=', 'mm.user_id')
                    ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')->join('roles as role', 'role.id', '=', 'mr.role_id')
                    ->where('mr.model_type', $user->getMorphClass())->where('mr.merchant_id', $shop->id)->where('role.name', 'admin')
                    ->where('mm.merchant_id', $shop->id)->where('u.assigned_merchant_id', $shop->id)->where('u.id', '!=', $user->id)
                    ->where('u.is_platform_admin', false)->lockForUpdate()->first();
                abort_unless($replacement, 409, 'Siapkan admin pengganti untuk setiap toko yang ditinggalkan.');
            }
            $user->assigned_merchant_id = $d['merchant_id'];
            $user->save();
            $this->settings->audit($r->user()->id, 'account.assigned', ['user_id' => $user->id, 'before' => $d['previous'], 'after' => $d['merchant_id'], 'reason' => $d['reason']]);

            return ['assigned' => $user->assigned_merchant_id];
        }, 3);
    }

    public function reconciliation(Request $r)
    {
        $this->settings->authorize($r);
        $payments = DB::table('gateway_payments as g')->join('tenants as t', 't.id', '=', 'g.tenant_id')->where('t.is_sandbox', false)
            ->where('g.purpose', 'subscription')->whereIn('g.status', ['paid', 'review'])
            ->orderByDesc('g.created_at')->select('g.id', 'g.status', 'g.amount_minor', 'g.tenant_id', 'g.plan_id', 't.name', 'g.paid_at')
            ->paginate(20);
        $matches = DB::table('platform_subscription_events')->where('kind', 'payment_verified')
            ->whereIn('reference', $payments->pluck('id')->map(fn ($id) => 'XENDIT-'.$id))
            ->get(['reference', 'tenant_id', 'subscription_plan_id', 'amount_minor'])->groupBy('reference');

        return $payments->through(function ($p) use ($matches) {
            $events = $matches->get('XENDIT-'.$p->id, collect());
            $issue = match (true) {
                $p->status === 'review' => 'review',
                $events->isEmpty() => 'missing',
                $events->count() > 1 => 'duplicate',
                $events[0]->amount_minor != $p->amount_minor || $events[0]->tenant_id != $p->tenant_id || $events[0]->subscription_plan_id != $p->plan_id => 'mismatch',
                default => 'matched'
            };

            return [...(array) $p, 'issue' => $issue];
        });
    }

    public function analytics(Request $r)
    {
        $this->settings->authorize($r);
        $d = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $from = Carbon::parse($d['from'], 'Asia/Jakarta');
        $until = Carbon::parse($d['to'], 'Asia/Jakarta')->addDay();
        abort_if($from->diffInDays($until) > 366, 422, 'Maksimal 366 hari.');
        $series = [];
        for ($day = $from->copy(); $day->lt($until); $day->addDay()) {
            $series[$day->toDateString()] = ['day' => $day->toDateString(), 'revenue' => 0, 'new' => 0];
        }
        $range = [$from->utc(), $until->utc()->subSecond()];
        $tenants = DB::table('tenants')->where('is_sandbox', false)->whereIn('owner_id', DB::table('users')->whereNull('deleted_at')->select('id'));
        $payments = DB::table('platform_subscription_events')->where('kind', 'payment_verified')->whereIn('tenant_id', (clone $tenants)->select('id'));
        foreach ((clone $payments)->whereBetween('created_at', $range)->select('created_at', 'amount_minor')->cursor() as $event) {
            $series[Carbon::parse($event->created_at, 'UTC')->timezone('Asia/Jakarta')->toDateString()]['revenue'] += (int) $event->amount_minor;
        }
        foreach ((clone $tenants)->whereBetween('created_at', $range)->select('created_at')->cursor() as $tenant) {
            $series[Carbon::parse($tenant->created_at, 'UTC')->timezone('Asia/Jakarta')->toDateString()]['new']++;
        }
        $subs = DB::table('tenant_subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.is_sandbox', false)->whereIn('t.owner_id', DB::table('users')->whereNull('deleted_at')->select('id'))
            ->whereIn('s.status', ['active', 'trial'])->where(fn ($q) => $q->whereNull('s.ends_at')->orWhere('s.ends_at', '>', now()));
        $latest = (clone $payments)->whereNotIn('id', DB::table('subscription_payment_reversals')->select('payment_event_id'))->selectRaw('max(id) as id')->groupBy('tenant_id');
        $paid = (clone $subs)->join('platform_subscription_events as e', 'e.tenant_id', '=', 's.tenant_id')->whereIn('e.id', $latest)
            ->whereColumn('e.subscription_plan_id', 's.subscription_plan_id')->where('s.status', 'active')->get(['e.after_snapshot', 'e.amount_minor']);
        $mrr = 0;
        $unknown = 0;
        foreach ($paid as $row) {
            $snap = json_decode($row->after_snapshot, true);
            if (empty($snap['billing_days']) || ! isset($snap['unit_price_minor'])) {
                $unknown++;

                continue;
            }
            $mrr += ($snap['period_unit'] ?? 'day') === 'month' ? $snap['unit_price_minor'] : $snap['unit_price_minor'] * 30 / $snap['billing_days'];
        }
        $cohort = DB::table('platform_subscription_events')->where('kind', 'payment_verified')
            ->whereIn('tenant_id', (clone $tenants)->select('id'))->whereBetween('created_at', $range)
            ->whereNotIn('id', DB::table('subscription_payment_reversals')->select('payment_event_id'))
            ->where('before_snapshot->status', 'trial')->distinct()->count('tenant_id');

        return ['converted' => $cohort, 'series' => array_values($series), 'mrr' => round($mrr), 'unknown' => $unknown,
            'expiring' => (clone $subs)->where('s.ends_at', '<=', now()->addDays(7))->orderBy('s.ends_at')->limit(10)->get(['t.name', 's.ends_at', 's.status'])];
    }
}
