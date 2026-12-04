<?php

namespace App\Domains\Subscription;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionReversals
{
    public function preview(Request $request, int $payment)
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        return response()->json($this->context($payment))->header('Cache-Control', 'no-store');
    }

    private function context(int $payment): array
    {
        $event = DB::table('platform_subscription_events')->where('id', $payment)->where('kind', 'payment_verified')->firstOrFail();
        abort_if(DB::table('subscription_payment_reversals')->where('payment_event_id', $payment)->exists(), 409, 'Pembayaran sudah dibalik.');
        $latest = DB::table('platform_subscription_events as e')->where('e.tenant_id', $event->tenant_id)->where('e.kind', 'payment_verified')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subscription_payment_reversals as r')->whereColumn('r.payment_event_id', 'e.id'))->max('e.id');
        abort_unless((int) $latest === $payment, 409, 'Balik pembayaran terbaru terlebih dahulu.');
        $after = json_decode($event->after_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $before = $event->before_snapshot ? json_decode($event->before_snapshot, true, flags: JSON_THROW_ON_ERROR) : null;
        $current = DB::table('tenant_subscriptions')->where('tenant_id', $event->tenant_id)->first();
        foreach (['subscription_plan_id', 'status', 'ends_at'] as $field) {
            abort_unless(array_key_exists($field, $after) && $current && $after[$field] == $current->$field, 409, 'Langganan berubah atau snapshot tidak lengkap. Periksa audit sebelum koreksi.');
            abort_if($before !== null && ! array_key_exists($field, $before), 409, 'Snapshot sebelumnya tidak lengkap.');
        }
        $commission = DB::table('referral_commissions')->where('platform_subscription_event_id', $payment)->first();
        abort_if($commission && ! in_array($commission->status, ['pending', 'zero', 'void'], true), 409, 'Komisi sudah dibayar. Refund memerlukan pemulihan komisi yang belum tersedia.');
        $restore = $before ? array_intersect_key($before, array_flip(['subscription_plan_id', 'status', 'ends_at']))
            : ['subscription_plan_id' => $event->subscription_plan_id, 'status' => 'inactive', 'ends_at' => now()->toDateTimeString()];
        abort_unless(DB::table('subscription_plans')->where('id', $restore['subscription_plan_id'])->exists(), 409, 'Paket sebelumnya tidak tersedia.');

        return ['payment' => $event, 'restore' => $restore, 'plan_name' => DB::table('subscription_plans')->where('id', $restore['subscription_plan_id'])->value('name'), 'commission' => $commission];
    }

    public function reverse(Request $request, int $payment)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $data = $request->validate(['request_key' => ['required', 'regex:/^[a-f0-9]{32}$/'], 'reference' => ['required', 'string', 'max:120'], 'reason' => ['required', 'string', 'max:255'], 'confirmed' => ['required', 'accepted']]);
        $hash = hash('sha256', json_encode([$payment, $request->user()->id, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $payment, $data, $hash) {
            DB::table('subscription_plans')->orderBy('id')->lockForUpdate()->get();
            $source = DB::table('platform_subscription_events')->where('id', $payment)->where('kind', 'payment_verified')->firstOrFail();
            DB::table('tenants')->where('id', $source->tenant_id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('platform_subscription_events')->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->request_hash === $hash && $existing->kind === 'payment_reversed', 409, 'Kunci pengiriman sudah digunakan untuk data berbeda.');

                return response()->json($existing);
            }
            $referenceHash = hash('sha256', mb_strtolower(trim($data['reference'])));
            abort_if(DB::table('platform_subscription_events')->where('reference_hash', $referenceHash)->exists(), 409, 'Referensi sudah digunakan.');
            $context = $this->context($payment);
            $cashKey = substr(hash('sha256', 'subscription-refund:'.$data['request_key']), 0, 32);
            abort_if(DB::table('platform_cash_entries')->where('request_key', $cashKey)->exists(), 409, 'Kunci cashflow sudah digunakan.');
            $cash = null;
            if ($source->amount_minor > 0) {
                $cash = DB::table('platform_cash_entries')->insertGetId(['request_key' => $cashKey, 'request_hash' => $hash, 'user_id' => $request->user()->id, 'user_name' => $request->user()->name,
                    'title' => 'Refund langganan #'.$payment, 'direction' => 'out', 'method' => 'transfer', 'category' => 'other', 'source' => 'subscription_refund', 'amount_minor' => $source->amount_minor,
                    'notes' => $data['reference'].' · '.$data['reason'], 'is_demo' => (bool) DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('t.id', $source->tenant_id)->value('u.is_demo_account'), 'occurred_at' => now(), 'created_at' => now()]);
            }
            $id = DB::table('platform_subscription_events')->insertGetId(['tenant_id' => $source->tenant_id, 'subscription_plan_id' => $source->subscription_plan_id, 'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name,
                'kind' => 'payment_reversed', 'request_key' => $data['request_key'], 'request_hash' => $hash, 'amount_minor' => $source->amount_minor, 'reference' => $data['reference'], 'reference_hash' => $referenceHash, 'notes' => $data['reason'],
                'before_snapshot' => json_encode((array) DB::table('tenant_subscriptions')->where('tenant_id', $source->tenant_id)->first(), JSON_THROW_ON_ERROR), 'after_snapshot' => json_encode([...$context['restore'], 'payment_event_id' => $payment], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            DB::table('subscription_payment_reversals')->insert(['payment_event_id' => $payment, 'reversal_event_id' => $id, 'cash_entry_id' => $cash, 'created_at' => now()]);
            DB::table('tenant_subscriptions')->where('tenant_id', $source->tenant_id)->update([...$context['restore'], 'updated_at' => now()]);
            if (($commission = $context['commission']) && $commission->status !== 'void') {
                DB::table('referral_commissions')->where('id', $commission->id)->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => $data['reason']]);
                $code = DB::table('tenant_referrals')->where('id', $commission->tenant_referral_id)->value('referral_code_id');
                DB::table('referral_events')->insert(['referral_code_id' => $code, 'commission_id' => $commission->id, 'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name,
                    'action' => 'commission_voided', 'before_snapshot' => json_encode(['status' => $commission->status], JSON_THROW_ON_ERROR), 'after_snapshot' => json_encode(['status' => 'void', 'payment_reversal_id' => $id], JSON_THROW_ON_ERROR), 'reason' => $data['reason'], 'created_at' => now()]);
            }

            return response()->json(DB::table('platform_subscription_events')->find($id), 201);
        }, 3);
    }
}
