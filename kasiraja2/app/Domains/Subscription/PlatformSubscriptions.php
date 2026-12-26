<?php

namespace App\Domains\Subscription;

use App\Support\PageSize;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlatformSubscriptions
{
    private function authorize(Request $request): void
    {
        abort_unless($request->user()?->is_platform_admin, 403);
    }

    public function plans(Request $request)
    {
        $this->authorize($request);

        return DB::table('subscription_plans')->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('id')->get();
    }

    public function savePlan(Request $request, ?int $plan = null)
    {
        $this->authorize($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price_minor' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'billing_days' => ['required', 'integer', 'in:30'],
            'period_unit' => ['sometimes','in:month'],
            'user_limit' => ['required', 'integer', 'between:1,100000'],
            'merchant_limit' => ['required', 'integer', 'in:1'],
            'product_limit' => ['required', 'integer', 'between:1,1000000'],
            'trial_days' => ['required', 'integer', 'between:0,90'],
            'staff_invitations' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'ai_daily_limit' => ['sometimes', 'integer', 'between:0,100000'],
            'features' => ['sometimes', 'nullable', 'array'],
            'features.*' => ['string', Rule::in(['recipes', 'promotions', 'loyalty', 'advanced_reports', 'ai'])],
            'recommended' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('features', $data)) {
            $data['features'] = $data['features'] === null ? null : json_encode($data['features']);
        }

        $data['period_unit'] = 'month';
        $data['published'] = true;
        return DB::transaction(function () use ($request, $data, $plan) {
            // Serialize changes to the single default plan, including concurrent creates.
            DB::table('subscription_plans')->orderBy('id')->lockForUpdate()->get();
            $before = $plan ? DB::table('subscription_plans')->find($plan) : null;
            abort_if($plan && ! $before, 404);
            abort_if($before?->archived_at, 409, 'Paket sudah diarsipkan. Buat paket baru.');
            abort_if($before?->is_default && ! $data['is_default'], 409, 'Pilih paket default pengganti terlebih dahulu.');
            if ($before?->code) {
                $data['merchant_limit'] = 1;
                $values = array_intersect_key((array) $before, array_flip(['name', 'price_minor', 'billing_days', 'user_limit', 'merchant_limit', 'product_limit', 'trial_days', 'staff_invitations', 'is_default', 'features', 'ai_daily_limit', 'code', 'recommended']));
                $values = array_replace($values, $data);
                $values['version'] = (int) DB::table('subscription_plans')->where('code', $before->code)->max('version') + 1;
                DB::table('subscription_plans')->where('code', $before->code)->update(['published' => false]);
                if ($values['is_default']) {
                    DB::table('subscription_plans')->where('is_default', true)->update(['is_default' => false]);
                }
                $new = DB::table('subscription_plans')->insertGetId([...$values, 'published' => true, 'created_at' => now(), 'updated_at' => now()]);
                $this->event($request, $new, 'plan_saved', $before, DB::table('subscription_plans')->find($new));

                return response()->json(DB::table('subscription_plans')->find($new), 201);
            }

            abort_if($before?->is_default && ! $data['is_default'], 409, 'Pilih paket default pengganti terlebih dahulu.');
            if ($before && DB::table('tenant_subscriptions')->where('subscription_plan_id', $plan)->exists()) {
                abort_if(array_key_exists('features', $data) && json_decode($before->features ?? 'null', true) !== json_decode($data['features'] ?? 'null', true), 409, 'Hak fitur paket legacy yang digunakan tidak dapat diubah. Buat versi paket baru.');
                foreach (['user_limit', 'merchant_limit', 'product_limit', 'staff_invitations', 'ai_daily_limit'] as $field) {
                    abort_if(array_key_exists($field, $data) && (int) $before->$field !== (int) $data[$field], 409, 'Kuota paket yang digunakan tidak dapat diubah. Buat paket baru.');
                }
            }
            if ($data['is_default']) {
                DB::table('subscription_plans')->where('is_default', true)->update(['is_default' => false, 'updated_at' => now()]);
            }
            if ($plan) {
                DB::table('subscription_plans')->where('id', $plan)->update([...$data, 'updated_at' => now()]);
            } else {
                $plan = DB::table('subscription_plans')->insertGetId([...$data, 'created_at' => now(), 'updated_at' => now()]);
            }
            $after = DB::table('subscription_plans')->find($plan);
            $this->event($request, $plan, 'plan_saved', $before, $after);

            return response()->json($after, $before ? 200 : 201);
        }, 3);
    }

    public function archivePlan(Request $request, int $plan)
    {
        $this->authorize($request);

        return DB::transaction(function () use ($request, $plan) {
            $before = DB::table('subscription_plans')->where('id', $plan)->lockForUpdate()->first();
            abort_unless($before, 404);
            abort_if($before->is_default, 409, 'Paket default tidak dapat diarsipkan.');
            if (! $before->archived_at) {
                DB::table('subscription_plans')->where('id', $plan)->update(['archived_at' => now(), 'updated_at' => now()]);
                $this->event($request, $plan, 'plan_archived', $before, DB::table('subscription_plans')->find($plan));
            }

            return response()->json(['message' => 'Paket diarsipkan. Langganan berjalan tetap berlaku.']);
        }, 3);
    }

    public function tenants(Request $request)
    {
        $this->authorize($request);
        $data = $request->validate(['status' => 'nullable|in:active,trial,expired,expiring', 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return DB::table('tenants as t')->where('t.is_sandbox', false)->join('users as owner', 'owner.id', '=', 't.owner_id')->whereNull('owner.deleted_at')
            ->leftJoin('tenant_subscriptions as s', 's.tenant_id', '=', 't.id')
            ->leftJoin('subscription_plans as p', 'p.id', '=', 's.subscription_plan_id')
            ->when($data['search'] ?? '', fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('t.name', 'like', '%'.$search.'%')->orWhere('owner.email', 'like', '%'.$search.'%')))
            ->when(($data['status'] ?? null) === 'expiring', fn ($q) => $q->whereIn('s.status', ['active', 'trial'])->whereBetween('s.ends_at', [now(), now()->addDays(7)]))
            ->when(($data['status'] ?? null) === 'expiring' ? null : ($data['status'] ?? null), fn ($q, $status) => $status === 'expired'
                ? $q->where('s.ends_at', '<=', now())
                : $q->where('s.status', $status)->where(fn ($sub) => $sub->whereNull('s.ends_at')->orWhere('s.ends_at', '>', now())))
            ->select('t.id', 't.name', 'owner.name as owner_name', 'owner.email', 's.status', 's.ends_at', 'p.name as plan_name', 'p.code as plan_code', 's.subscription_plan_id')
            ->selectSub(DB::table('merchants')->selectRaw('count(*)')->whereColumn('tenant_id', 't.id')->whereNull('archived_at'), 'branch_count')
            ->when(($data['status']??'')==='expiring',fn($q)=>$q->orderBy('s.ends_at'))->orderByDesc('t.id')->paginate(PageSize::get());
    }

    public function activate(Request $request, int $tenant)
    {
        $this->authorize($request);
        $data = $request->validate([
            'subscription_plan_id' => ['required', 'integer'],
            'periods' => ['required', 'integer', 'between:1,12'],
            'request_key' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/'],
            'reference' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_verified' => ['required', 'accepted'],
            'expected_price_minor' => ['required', 'integer', 'min:0'],
            'expected_billing_days' => ['required', 'integer', 'between:1,366'],
            'starts_on' => ['nullable','date_format:Y-m-d'],
        ]);
        $hash = hash('sha256', json_encode([$tenant, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $tenant, $data, $hash) {
            // Manual platform billing is infrequent; serialize payments and plan edits.
            DB::table('subscription_plans')->orderBy('id')->lockForUpdate()->get();
            abort_unless(DB::table('tenants')->where('id', $tenant)->lockForUpdate()->first(), 404);
            $existing = DB::table('platform_subscription_events')->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_if($existing->request_hash !== $hash, 409, 'Kunci pengiriman telah digunakan untuk data berbeda.');

                return response()->json($existing);
            }
            $referenceHash = hash('sha256', mb_strtolower(trim($data['reference'])));
            abort_if(DB::table('platform_subscription_events')->where('reference_hash', $referenceHash)->exists(), 409, 'Referensi pembayaran sudah dicatat. Periksa riwayat audit.');
            abort_if(DB::table('gateway_payments')->where('tenant_id', $tenant)->where('purpose', 'subscription')
                ->whereIn('status', ['created','pending','review'])->exists(),409,'Rekonsiliasi tagihan gateway sebelum aktivasi manual.');
            $plan = StorePlanCatalog::query()->where('id', $data['subscription_plan_id'])->lockForUpdate()->first();
            abort_unless($plan && ! $plan->archived_at, 422, 'Paket tidak tersedia.');
            abort_if((int) $plan->price_minor !== (int) $data['expected_price_minor']
                || (int) $plan->billing_days !== (int) $data['expected_billing_days'], 409, 'Harga atau durasi paket berubah. Muat ulang sebelum verifikasi.');
            abort_if(DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->count() > $plan->merchant_limit
                || DB::table('products')->where('tenant_id', $tenant)->whereNull('deleted_at')->count() > $plan->product_limit
                || DB::table('merchant_memberships')->where('tenant_id', $tenant)->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->select('id'))->distinct()->count('user_id') > $plan->user_limit,
                409, 'Pemakaian toko aktif melebihi kuota paket tujuan. Arsipkan toko tambahan atau pilih paket dengan kuota yang sesuai.');
            $before = DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->first();
            $start = now();
            // Preserve remaining paid time only when renewing the same paid plan.
            if ($before && $before->status === 'active' && $before->subscription_plan_id === $plan->id) {
                abort_if($before->ends_at === null, 409, 'Langganan tanpa batas waktu tidak perlu diperpanjang.');
                if (Carbon::parse($before->ends_at)->gt($start)) {
                    $start = Carbon::parse($before->ends_at);
                }
            }
            $preview = SubscriptionPreview::calculate($tenant,$plan,$before,$data);
            $after = ['subscription_plan_id' => $plan->id, 'status' => 'active',
                'ends_at' => $preview['ends_at']];
            DB::table('tenant_subscriptions')->updateOrInsert(['tenant_id' => $tenant], [
                ...$after, 'billing_anchor' => $preview['billing_anchor'], 'created_at' => $before?->created_at ?? now(), 'updated_at' => now(),
            ]);
            $id = $this->event($request, $plan->id, 'payment_verified', $before, [
                ...$after, 'plan_name' => $plan->name, 'unit_price_minor' => $plan->price_minor,
                'period_unit' => $plan->period_unit ?? 'day', 'billing_anchor' => $preview['billing_anchor'], 'billing_days' => $plan->billing_days, 'periods' => $data['periods'],
            ], ['tenant_id' => $tenant, 'request_key' => $data['request_key'], 'request_hash' => $hash,
                'amount_minor' => $plan->price_minor * $data['periods'], 'reference' => $data['reference'], 'reference_hash' => $referenceHash, 'notes' => $data['notes'] ?? null]);

            app(ReferralProgram::class)->accrue($id);

            return response()->json(DB::table('platform_subscription_events')->find($id), 201);
        }, 3);
    }

    public function history(Request $request)
    {
        $this->authorize($request);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')]]);

        return DB::table('platform_subscription_events as e')->leftJoin('tenants as t', 't.id', '=', 'e.tenant_id')
            ->leftJoin('subscription_payment_reversals as r', 'r.payment_event_id', '=', 'e.id')
            ->select('e.*', 't.name as tenant_name', 'r.id as reversal_id')->when($data['tenant_id'] ?? null, fn ($q, $id) => $q->where('e.tenant_id', $id))
            ->orderByDesc('e.id')->paginate(PageSize::get());
    }

    private function event(Request $request, int $plan, string $kind, mixed $before, mixed $after, array $extra = []): int
    {
        return DB::table('platform_subscription_events')->insertGetId([
            'subscription_plan_id' => $plan, 'kind' => $kind, 'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name, 'before_snapshot' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_snapshot' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now(), ...$extra,
        ]);
    }
}
