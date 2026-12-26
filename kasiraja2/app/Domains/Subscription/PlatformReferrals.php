<?php

namespace App\Domains\Subscription;

use App\Domains\Operations\CashAmounts;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformReferrals
{
    private function authorize(Request $request): void
    {
        abort_unless($request->user()?->is_platform_admin, 403);
    }

    public function codes(Request $request)
    {
        $this->authorize($request);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1'], 'include_demo' => ['nullable', 'boolean']]);

        return DB::table('referral_codes as c')->leftJoin('tenants as t', 't.id', '=', 'c.referrer_tenant_id')->join('users as u', 'u.id', '=', 'c.referrer_user_id')
            ->whereNull('c.deleted_at')->where('c.is_demo', false)->where('u.is_demo_account', false)->whereNull('u.deleted_at')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('merchant_memberships as sm')->join('tenants as st', 'st.id', '=', 'sm.tenant_id')->whereColumn('sm.user_id', 'u.id')->where('st.is_sandbox', true)->whereColumn('sm.user_id', '!=', 'st.owner_id'))
            ->when($data['search'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('c.code', 'like', '%'.$term.'%')->orWhere('c.name', 'like', '%'.$term.'%')->orWhere('t.name', 'like', '%'.$term.'%')))
            ->select('c.*', 't.name as partner_name', 'u.email as partner_email')->selectSub(DB::table('tenant_referrals')->selectRaw('COUNT(*)')->whereColumn('referral_code_id', 'c.id'), 'referred_count')
            ->orderByDesc('c.id')->paginate(PageSize::get());
    }

    public function save(Request $request, ?int $code = null)
    {
        $this->authorize($request);
        $data = $request->validate(['code' => [$code ? 'prohibited' : 'required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]{2,31}$/D'],
            'referrer_tenant_id' => [$code ? 'prohibited' : 'required', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:120'], 'rate_bps' => ['required', 'integer', 'between:1,10000'],
            'reason' => [$code ? 'required' : 'nullable', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $code, $data) {
            $before = $code ? DB::table('referral_codes')->where('id', $code)->lockForUpdate()->firstOrFail() : null;
            abort_if($before?->archived_at, 409, 'Pulihkan kode sebelum mengubah tarif.');
            if ($code) {
                DB::table('referral_codes')->where('id', $code)->update(['name' => $data['name'], 'rate_bps' => $data['rate_bps'], 'updated_at' => now()]);
            } else {
                $partner = DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('t.id', $data['referrer_tenant_id'])->firstOrFail(['t.id', 't.owner_id', 'u.is_demo_account']);
                $inserted = DB::table('referral_codes')->insertOrIgnore(['code' => strtoupper($data['code']), 'name' => $data['name'], 'referrer_tenant_id' => $partner->id, 'referrer_user_id' => $partner->owner_id,
                    'rate_bps' => $data['rate_bps'], 'is_demo' => $partner->is_demo_account, 'created_at' => now(), 'updated_at' => now()]);
                abort_unless($inserted === 1, 409, 'Kode referral sudah digunakan.');
                $code = DB::table('referral_codes')->where('code', strtoupper($data['code']))->value('id');
            }
            $after = DB::table('referral_codes')->find($code);
            $this->audit($request, $code, null, 'code_saved', $before, $after, $data['reason'] ?? null);

            return response()->json($after, $before ? 200 : 201);
        }, 3);
    }

    public function archive(Request $request, int $code)
    {
        $this->authorize($request);
        $data = $request->validate(['archived' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $code, $data) {
            $before = DB::table('referral_codes')->where('id', $code)->lockForUpdate()->firstOrFail();
            if (($before->archived_at !== null) !== (bool) $data['archived']) {
                DB::table('referral_codes')->where('id', $code)->update(['archived_at' => $data['archived'] ? now() : null, 'updated_at' => now()]);
                $this->audit($request, $code, null, $data['archived'] ? 'code_archived' : 'code_restored', $before, DB::table('referral_codes')->find($code), $data['reason']);
            }

            return response()->json(DB::table('referral_codes')->find($code));
        }, 3);
    }

    public function commissions(Request $request)
    {
        $this->authorize($request);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1'], 'include_demo' => ['nullable', 'boolean']]);
        $query = $this->commissionQuery()->where('c.is_demo', false)->where('a.is_demo', false)->where('r.is_demo', false)->where('t.is_sandbox', false);
        $totals = (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN c.status='pending' THEN c.amount_minor ELSE 0 END),0) as pending_minor, COALESCE(SUM(CASE WHEN c.status='paid' THEN c.amount_minor ELSE 0 END),0) as paid_minor")->first();
        $rows = $query->when($data['search'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('a.code_snapshot', 'like', '%'.$term.'%')->orWhere('t.name', 'like', '%'.$term.'%')->orWhere('p.name', 'like', '%'.$term.'%')))
            ->select('c.*', 'a.code_snapshot', 'a.rate_bps', 'a.referral_code_id', 't.name as tenant_name', 'p.name as partner_name')->orderByDesc('c.id')->paginate(PageSize::get());

        return response()->json(['records' => $rows, 'totals' => ['pending_minor' => (int) $totals->pending_minor, 'paid_minor' => (int) $totals->paid_minor]])->header('Cache-Control', 'no-store');
    }

    public function payout(Request $request, int $commission)
    {
        $this->authorize($request);
        $data = $request->validate(['request_key' => ['required', CashAmounts::REQUEST_KEY], 'reference' => ['required', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        $hash = hash('sha256', json_encode([$commission, $request->user()->id, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $commission, $data, $hash) {
            DB::table('subscription_plans')->orderBy('id')->lockForUpdate()->get(['id']);
            $row = DB::table('referral_commissions')->where('id', $commission)->lockForUpdate()->firstOrFail();
            if ($row->status === 'paid') {
                abort_unless($row->payout_request_key === $data['request_key'] && $row->payout_hash === $hash, 409, 'Komisi sudah dicatat dibayar.');

                return response()->json($row);
            }
            abort_unless($row->status === 'pending' && $row->amount_minor > 0, 409, 'Komisi tidak dapat dibayar.');
            $referenceHash = hash('sha256', mb_strtolower($data['reference']));
            abort_if(DB::table('referral_commissions')->where('payout_request_key', $data['request_key'])->orWhere('reference_hash', $referenceHash)->exists(), 409, 'Kunci atau referensi pembayaran sudah dipakai.');
            $attribution = DB::table('tenant_referrals')->find($row->tenant_referral_id);
            $cashKey = substr(hash('sha256', 'referral-payout:'.$data['request_key']), 0, 32);
            abort_if(DB::table('platform_cash_entries')->where('request_key', $cashKey)->exists(), 409, 'Kunci ledger sudah dipakai.');
            $cash = DB::table('platform_cash_entries')->insertGetId(['source' => 'referral', 'request_key' => $cashKey, 'request_hash' => $hash, 'user_id' => $request->user()->id, 'user_name' => $request->user()->name,
                'title' => 'Komisi referral '.$attribution->code_snapshot, 'direction' => 'out', 'method' => 'transfer', 'category' => 'marketing', 'amount_minor' => $row->amount_minor, 'is_demo' => $row->is_demo,
                'notes' => 'Referensi: '.$data['reference'].'. '.($data['notes'] ?? ''), 'occurred_at' => now(), 'created_at' => now()]);
            DB::table('referral_commissions')->where('id', $commission)->update(['status' => 'paid', 'cash_entry_id' => $cash, 'payout_request_key' => $data['request_key'], 'payout_hash' => $hash,
                'reference' => $data['reference'], 'reference_hash' => $referenceHash, 'paid_at' => now(), 'paid_by' => $request->user()->id, 'paid_by_name' => $request->user()->name]);
            $after = DB::table('referral_commissions')->find($commission);
            $this->audit($request, $attribution->referral_code_id, $commission, 'commission_paid', $row, $after, isset($data['notes']) ? mb_substr($data['notes'], 0, 255) : null);

            return response()->json($after, 201);
        }, 3);
    }

    public function void(Request $request, int $commission)
    {
        $this->authorize($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $commission, $data) {
            $before = DB::table('referral_commissions')->where('id', $commission)->lockForUpdate()->firstOrFail();
            abort_unless($before->status === 'pending', 409, 'Hanya komisi menunggu yang dapat dibatalkan.');
            DB::table('referral_commissions')->where('id', $commission)->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => $data['reason']]);
            $code = DB::table('tenant_referrals')->where('id', $before->tenant_referral_id)->value('referral_code_id');
            $this->audit($request, $code, $commission, 'commission_voided', $before, DB::table('referral_commissions')->find($commission), $data['reason']);

            return response()->json(['message' => 'Komisi dibatalkan.']);
        }, 3);
    }

    public function detail(Request $request, int $code)
    {
        $this->authorize($request);
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'event_page' => ['nullable', 'integer', 'min:1']]);
        abort_unless(DB::table('referral_codes')->where('id', $code)->exists(), 404);

        return response()->json(['attributions' => DB::table('tenant_referrals as a')->join('tenants as t', 't.id', '=', 'a.tenant_id')->where('a.referral_code_id', $code)->select('a.*', 't.name as tenant_name')->orderByDesc('a.id')->paginate(PageSize::get()),
            'events' => DB::table('referral_events')->where('referral_code_id', $code)->orderByDesc('id')->select('id', 'actor_name', 'action', 'reason', 'created_at')->paginate(PageSize::get('event_per_page'), ['*'], 'event_page')])->header('Cache-Control', 'no-store');
    }

    private function commissionQuery()
    {
        return DB::table('referral_commissions as c')->join('tenant_referrals as a', 'a.id', '=', 'c.tenant_referral_id')->join('tenants as t', 't.id', '=', 'a.tenant_id')
            ->join('referral_codes as r', 'r.id', '=', 'a.referral_code_id')->leftJoin('tenants as p', 'p.id', '=', 'r.referrer_tenant_id');
    }

    private function audit(Request $request, int $code, ?int $commission, string $action, mixed $before, mixed $after, ?string $reason): void
    {
        DB::table('referral_events')->insert(['referral_code_id' => $code, 'commission_id' => $commission, 'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name, 'action' => $action,
            'before_snapshot' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR), 'after_snapshot' => json_encode($after, JSON_THROW_ON_ERROR), 'reason' => $reason, 'created_at' => now()]);
    }
}
