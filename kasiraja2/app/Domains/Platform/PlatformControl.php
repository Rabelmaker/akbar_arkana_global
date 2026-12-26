<?php

namespace App\Domains\Platform;

use App\Domains\Ai\Qwen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlatformControl
{
    public function __construct(private PlatformSettings $settings) {}

    public function dashboard(Request $r)
    {
        $this->settings->authorize($r);
        $now = now();
        $owners = DB::table('users')->whereNull('deleted_at')->select('id');

        return response()->json([
            'health' => ['Database'=>true,'Scheduler'=>cache()->has('platform.scheduler'),'Queue'=>cache()->has('platform.worker')],
            'stores' => DB::table('merchants')->whereNull('archived_at')->whereIn('tenant_id',DB::table('tenants')->where('is_sandbox',false)->whereIn('owner_id',$owners)->select('id'))->count(),
            'incidents' => \Illuminate\Support\Facades\Schema::hasTable('security_incidents') ? DB::table('security_incidents')->where('state','open')->count() : null,
            'monthly' => (int) DB::table('platform_subscription_events')->whereIn('tenant_id',DB::table('tenants')->where('is_sandbox',false)->whereIn('owner_id',$owners)->select('id'))->where('kind','payment_verified')->where('created_at','>=',now('Asia/Jakarta')->startOfMonth()->utc())->sum('amount_minor'),
            'plans' => DB::table('tenant_subscriptions as s')->join('tenants as t','t.id','=','s.tenant_id')->join('subscription_plans as p','p.id','=','s.subscription_plan_id')->where('t.is_sandbox',false)->whereIn('t.owner_id',$owners)->whereIn('s.status',['active','trial'])->where(fn($q)=>$q->whereNull('s.ends_at')->orWhere('s.ends_at','>',$now))->groupBy('p.name')->selectRaw('p.name, count(*) as total')->get(),
            'tenants' => DB::table('tenants')->where('is_sandbox', false)->whereIn('owner_id',$owners)->count(),
            'active' => DB::table('tenant_subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.is_sandbox', false)->whereIn('t.owner_id',$owners)->where('status', 'active')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->count(),
            'trial' => DB::table('tenant_subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.is_sandbox', false)->whereIn('t.owner_id',$owners)->where('status', 'trial')->where('ends_at', '>', $now)->count(),
            'expired' => DB::table('tenant_subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.is_sandbox', false)->whereIn('t.owner_id',$owners)->where('ends_at', '<=', $now)->count(),
            'revenue_minor' => (int) DB::table('platform_subscription_events')->whereIn('tenant_id', DB::table('tenants')->where('is_sandbox', false)->whereIn('owner_id',$owners)->select('id'))->where('kind', 'payment_verified')->sum('amount_minor'),
            'pending' => DB::table('gateway_payments')->whereIn('tenant_id', DB::table('tenants')->where('is_sandbox', false)->whereIn('owner_id',$owners)->select('id'))->whereIn('status', ['created', 'pending'])->count(), 'failed' => DB::table('gateway_payments')->whereIn('tenant_id', DB::table('tenants')->where('is_sandbox', false)->whereIn('owner_id',$owners)->select('id'))->whereIn('status', ['failed', 'expired'])->count(),
            'ai_today' => DB::table('ai_calls')->where('created_at', '>=', now('UTC')->startOfDay())->count(), 'ai_failures' => DB::table('ai_calls')->where('status', 'error')->count(),
            'gateway' => ['configured' => IPaymu::ready() || app(Xendit::class)->ready(), 'mode' => config('gateway.mode')],
            'maintenance' => $this->settings->maintaining(), 'activity' => DB::table('platform_audits')->orderByDesc('id')->limit(5)->get()]);
    }

    public function show(Request $r, string $key)
    {
        $this->settings->authorize($r);
        abort_unless(array_key_exists($key, PlatformSettings::DEFAULTS), 404);

        return response()->json([...$this->settings->get($key), ...($key === 'ai' ? ['configured' => app(Qwen::class)->configured()] : [])]);
    }

    public function save(Request $r, string $key)
    {
        $this->settings->authorize($r);
        if ($key === 'maintenance' && $r->boolean('enabled') && ! $r->filled('starts_at')) {
            $r->merge(['starts_at' => now()->toIso8601String()]);
        }
        $rules = match ($key) {
            'trial' => ['enabled' => 'required|boolean', 'days' => 'required|integer|between:0,90', 'plan_code' => ['required', Rule::in(['starter', 'growth', 'pro'])]],
            'ai' => ['translation_daily_limit' => 'sometimes|integer|between:0,1000000', 'enabled' => 'required|boolean', 'waiter_enabled' => 'required|boolean', 'translations_enabled' => 'required|boolean', 'model' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._:-]+$/'], 'global_daily_limit' => 'required|integer|between:1,1000000', 'tenant_daily_limit' => 'required|integer|between:1,100000', 'store_daily_limit' => 'required|integer|between:1,100000'],
            'seo' => ['title' => 'required|string|max:160', 'description' => 'required|string|max:320', 'canonical_url' => ['nullable', 'url:https'], 'organization' => 'required|string|max:120', 'social_image' => ['nullable', 'url:https'], 'favicon' => ['nullable', 'url:https']],
            'maintenance' => ['enabled' => 'required|boolean', 'title' => 'required|string|max:160', 'message' => 'required|string|max:1500', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date|after:starts_at'],default => abort(404)
        };
        $data = $r->validate($rules);
        if ($key === 'ai' && ! array_key_exists('translation_daily_limit', $data)) {
            $data['translation_daily_limit'] = $this->settings->get('ai')['translation_daily_limit'];
        }
        DB::transaction(function () use ($r, $key, $data) {
            $this->settings->set($key, $data);
            $this->settings->audit($r->user()->id, 'settings.'.$key, $data);
        });

        return $this->show($r, $key);
    }

    public function announcements(Request $r)
    {
        $this->settings->authorize($r);

        return DB::table('platform_announcements')->whereNull('deleted_at')->orderByDesc('id')->paginate(20);
    }

    public function saveAnnouncement(Request $r, ?int $announcement = null)
    {
        $this->settings->authorize($r);
        $data = $r->validate(['title' => 'required|string|max:160', 'body' => 'required|string|max:3000', 'level' => 'required|in:info,warning,success', 'audience' => 'required|in:all,merchant,customer', 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at', 'enabled' => 'required|boolean']);

        return DB::transaction(function () use ($r, $announcement, $data) {
            if ($announcement) {
                abort_unless(DB::table('platform_announcements')->where('id', $announcement)->exists(), 404);
                DB::table('platform_announcements')->where('id', $announcement)->update([...$data, 'updated_at' => now()]);
            } else {
                $announcement = DB::table('platform_announcements')->insertGetId([...$data, 'created_at' => now(), 'updated_at' => now()]);
            }$this->settings->audit($r->user()->id, 'announcement.saved', ['id' => $announcement, ...$data]);

            return response()->json(DB::table('platform_announcements')->find($announcement));
        });
    }

    public function notices(Request $r)
    {
        $audience = $r->query('audience') === 'customer' ? 'customer' : 'merchant';

        return response()->json(['maintenance' => $this->settings->maintaining() ? $this->settings->get('maintenance') : null, 'announcements' => DB::table('platform_announcements')->where('enabled', true)->whereIn('audience', ['all', $audience])->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->orderByDesc('id')->get(['id', 'title', 'body', 'level', 'ends_at'])]);
    }

    public function audits(Request $r)
    {
        $this->settings->authorize($r);

        return DB::table('platform_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->select('a.*', 'u.name as actor_name')->when($r->query('q'), fn ($q, $search) => $q->where('a.action', 'like', '%'.mb_substr($search, 0, 100).'%'))->orderByDesc('a.id')->paginate(20);
    }

    public function usage(Request $r)
    {
        $this->settings->authorize($r);

        return DB::table('merchants as m')->whereNull('m.archived_at')->when($r->query('q'), fn ($q, $search) => $q->where('m.name', 'like', '%'.mb_substr($search, 0, 100).'%'))->leftJoin('ai_calls as a', function ($j) {
            $j->on('a.merchant_id', '=', 'm.id')->where('a.created_at', '>=', now('UTC')->startOfDay());
        })->leftJoin('merchant_ai_settings as s', 's.merchant_id', '=', 'm.id')->groupBy('m.id', 'm.name', 'm.tenant_id', 's.waiter_enabled', 's.translations_enabled', 's.daily_limit')->selectRaw('m.id,m.name,m.tenant_id,s.waiter_enabled,s.translations_enabled,s.daily_limit,COUNT(a.id) as requests,COALESCE(SUM(a.input_tokens),0) as input_tokens,COALESCE(SUM(a.output_tokens),0) as output_tokens')->orderBy('m.name')->paginate(20)->through(function($row){
            $settings=app(\App\Domains\Ai\Qwen::class)->settings($row->id);
            $row->effective_limit=min($settings['daily_limit'],$settings['tenant_daily_limit'],$settings['global_daily_limit']);
            $row->remaining=max(0,$row->effective_limit-$row->requests);
            return $row;
        });
    }

    public function override(Request $r, int $merchant)
    {
        $this->settings->authorize($r);
        abort_unless(DB::table('merchants')->where('id', $merchant)->exists(), 404);
        $data = $r->validate(['waiter_enabled' => 'required|boolean', 'translations_enabled' => 'required|boolean', 'daily_limit' => 'required|integer|between:1,100000']);
        DB::transaction(function () use ($r, $merchant, $data) {
            DB::table('merchant_ai_settings')->updateOrInsert(['merchant_id' => $merchant], [...$data, 'created_at' => now(), 'updated_at' => now()]);
            $this->settings->audit($r->user()->id, 'ai.override', ['merchant_id' => $merchant, ...$data]);
        });

        return response()->json($data);
    }

    public function tenantAi(Request $r, int $tenant)
    {
        $this->settings->authorize($r);
        abort_unless(DB::table('tenants')->where('id', $tenant)->exists(), 404);
        $key = 'ai-tenant-'.$tenant;
        if ($r->isMethod('PUT')) {
            $data = $r->validate(['enabled' => 'required|boolean', 'waiter_enabled' => 'required|boolean', 'translations_enabled' => 'required|boolean', 'daily_limit' => 'required|integer|between:1,100000']);
            DB::transaction(function () use ($r, $key, $data, $tenant) {
                $this->settings->set($key, $data);
                $this->settings->audit($r->user()->id, 'ai.tenant_override', ['tenant_id' => $tenant, ...$data]);
            });
        }

        return response()->json(array_replace(['enabled' => true, 'waiter_enabled' => true, 'translations_enabled' => true, 'daily_limit' => $this->settings->get('ai')['tenant_daily_limit']], $this->settings->get($key)));
    }
}
