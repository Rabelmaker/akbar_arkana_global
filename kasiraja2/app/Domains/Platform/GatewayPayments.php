<?php

namespace App\Domains\Platform;

use App\Domains\Operations\CashAmounts;
use App\Domains\Operations\SplitPayments;
use App\Domains\Operations\StockReservations;
use App\Domains\Subscription\ReferralProgram;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GatewayPayments
{
    public function start(object $p)
    {
        if (in_array($p->status, ['paid', 'review', 'expired', 'failed', 'refunded', 'partial_refund'])) {
            return response()->json($p);
        }
        if (app(PlatformSettings::class)->sandbox($p->tenant_id)) {
            return response()->json($p);
        }
        if ($p->checkout_url) {
            return response()->json($p);
        }
        if ($p->amount_minor === 0) {
            $this->apply($p, ['status' => 'COMPLETED']);

            return response()->json(DB::table('gateway_payments')->find($p->id));
        }
        $base = rtrim(config('app.url'), '/');
        abort_unless(str_starts_with($base, 'https://') || app()->environment('local', 'testing'), 503, 'Gunakan URL HTTPS publik untuk gateway.');
        try {
            if ($p->business_id === IPaymu::ACCOUNT) {
                abort_unless(IPaymu::ready(),503);
                try {
                    return app(IPaymu::class)->start($p, $base);
                } catch (\DomainException $e) {
                    DB::table('gateway_payments')->where('id',$p->id)->update(['status'=>'failed','updated_at'=>now()]);
                    if ($p->order_id) {
                        DB::table('sales_orders')->where('id',$p->order_id)->update(['hold_locked'=>false]);
                    }
                    return response()->json(['status'=>'failed','message'=>$e->getMessage()]);
                } catch (\Throwable $e) {
                    DB::table('gateway_payments')->where('id',$p->id)->update(['status'=>'review','updated_at'=>now()]);
                    return response()->json(['status'=>'review','message'=>'Status tagihan belum pasti. Hubungi Super Admin sebelum membayar kembali.'],503);
                }
            }
            $data = app(Xendit::class)->request('POST', '/sessions', ['reference_id' => $p->id, 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'capture_method' => 'AUTOMATIC', 'allow_save_payment_method' => 'DISABLED', 'allowed_payment_channels' => $p->purpose === 'order' ? ['QRIS'] : null, 'metadata' => ['tenant_id' => (string) $p->tenant_id, 'merchant_id' => (string) (json_decode($p->snapshot, true)['merchant_id'] ?? ''), 'purpose' => $p->purpose], 'amount' => $p->amount_minor / 100, 'currency' => 'IDR', 'country' => 'ID', 'locale' => 'id', 'description' => $p->purpose === 'subscription' ? 'Langganan rejify' : 'Pesanan toko #'.$p->order_id, 'expires_at' => now()->addMinutes($p->order_id ? 15 : 1440)->toIso8601String(), 'success_return_url' => $base.'/payment-result/'.$p->id, 'cancel_return_url' => $base.'/payment-result/'.$p->id], $p->purpose === 'order' ? $p->business_id : null, $p->id);
            $id = $data['payment_session_id'] ?? null;
            abort_unless(is_string($id) && preg_match('/^[a-zA-Z0-9_-]+$/D', $id), 502, 'Respons sesi pembayaran tidak valid.');
            $url = app(Xendit::class)->checkoutUrl($data['payment_link_url'] ?? null);
            abort_unless($url, 502, 'Tautan pembayaran belum tersedia.');
            DB::table('gateway_payments')->where('id', $p->id)->update(['provider_id' => $id, 'checkout_url' => $url, 'status' => 'pending', 'updated_at' => now()]);

            return response()->json(DB::table('gateway_payments')->find($p->id));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['id' => $p->id, 'status' => 'created', 'message' => 'Sesi pembayaran belum siap. Coba lagi pada tagihan yang sama.'], 503);
        }
    }

    public function order(Request $r, string $token)
    {
        $o = app(SplitPayments::class)->resolve($token);
        $d = $r->validate(['request_key' => ['required', CashAmounts::REQUEST_KEY]]);
        $m = DB::table('merchants')->find($o->merchant_id);
        $sandbox = app(PlatformSettings::class)->sandbox($m->tenant_id);
        abort_unless($sandbox || IPaymu::ready() || app(Xendit::class)->ready(), 503, 'Gateway belum siap. Hubungi kasir.');

        return DB::transaction(function () use ($o, $d, $m, $sandbox) {
            DB::table('tenants')->where('id', $m->tenant_id)->lockForUpdate()->first();
            $order = DB::table('sales_orders')->where('id', $o->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->payment_status === 'pending' && ! in_array($order->status, ['cancelled', 'completed']), 409, 'Pesanan tidak dapat dibayar.');
            $account = DB::table('gateway_accounts')->where('tenant_id', $m->tenant_id)->first();
            abort_unless($sandbox || ($m->qris_mode === 'gateway' && (IPaymu::ready() || $account?->status === 'LIVE')), 422, 'Gateway toko belum aktif.');
            abort_unless(DB::table('order_payment_parts')->where('order_id', $o->id)->count() === 1, 409, 'Pembayaran gateway menggunakan tagihan penuh.');
            $same = DB::table('gateway_payments')->where('tenant_id', $m->tenant_id)->where('request_key', $d['request_key'])->first();
            if ($same) {
                abort_unless($same->order_id === $o->id, 409, 'Kunci pembayaran sudah digunakan.');

                return $this->start($same);
            }
            $old = DB::table('gateway_payments')->where('order_id', $o->id)->whereIn('status', ['created', 'pending', 'paid', 'review'])->first();
            if ($old) {
                return $this->start($old);
            }
            $id = (string) Str::uuid();
            DB::table('gateway_payments')->insert(['id' => $id, 'tenant_id' => $m->tenant_id, 'order_id' => $o->id, 'business_id' => IPaymu::ready() ? IPaymu::ACCOUNT : ($account?->business_id ?? 'sandbox'), 'request_key' => $d['request_key'], 'request_hash' => hash('sha256', $o->id.':'.$d['request_key']), 'purpose' => 'order', 'amount_minor' => $o->total_minor, 'snapshot' => json_encode(['merchant_id' => $m->id]), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('sales_orders')->where('id', $o->id)->update(['hold_locked' => true]);

            return $this->start(DB::table('gateway_payments')->find($id));
        });
    }

    public function webhook(Request $r)
    {
        $secret = config('gateway.webhook_token');
        abort_unless(is_string($secret) && $secret !== '' && hash_equals($secret, (string) $r->header('x-callback-token')), 401);
        $d = $r->validate(['event' => 'required|string|max:100', 'business_id' => 'required|string|max:160', 'data' => 'required|array']);
        if ($d['event'] === 'account.verification') {
            $id = $d['data']['id'] ?? $d['data']['account_id'] ?? null;
            $account = DB::table('gateway_accounts')->where('business_id', $id)->first();
            abort_unless($account, 404);
            $current = app(Xendit::class)->request('GET', '/v3/accounts/'.rawurlencode($account->business_id));
            DB::table('gateway_accounts')->where('tenant_id', $account->tenant_id)->update(['status' => $current['status'] ?? $account->status, 'updated_at' => now()]);

            return response()->json(['received' => true]);
        }
        if (in_array($d['event'], ['refund.succeeded', 'refund.failed'], true)) {
            return $this->refundNotification($d);
        }
        abort_unless(in_array($d['event'], ['payment_session.completed', 'payment_session.expired']), 422);
        $p = DB::table('gateway_payments')->where('provider_id', $d['data']['payment_session_id'] ?? '')->firstOrFail();
        abort_unless($p->business_id === $d['business_id'], 422, 'Akun pembayaran tidak sesuai.');

        return $this->reconcile($p);
    }

    public function reconcile(object $p)
    {
        if (app(PlatformSettings::class)->sandbox($p->tenant_id)) {
            return response()->json($p);
        }abort_unless($p->provider_id, 409, 'Sesi belum terbentuk. Ulangi pembuatan tagihan dengan kunci yang sama.');
        if ($p->business_id === IPaymu::ACCOUNT) {
            return app(IPaymu::class)->verify($p);
        }
        $data = app(Xendit::class)->request('GET', '/sessions/'.rawurlencode($p->provider_id), [], $p->purpose === 'order' ? $p->business_id : null);
        abort_unless(($data['reference_id'] ?? null) === $p->id && ($data['currency'] ?? null) === 'IDR' && CashAmounts::minor((string) ($data['amount'] ?? -1)) === $p->amount_minor && ($data['business_id'] ?? '') === $p->business_id, 422, 'Identitas atau nominal pembayaran tidak sesuai.');
        if (is_string($data['payment_id'] ?? null)) {
            $snapshot = json_decode($p->snapshot, true);
            $snapshot['provider_payment_id'] = $data['payment_id'];
            DB::table('gateway_payments')->where('id', $p->id)->update(['snapshot' => json_encode($snapshot)]);
            $p = DB::table('gateway_payments')->find($p->id);
        }
        $this->apply($p, $data);

        return response()->json(DB::table('gateway_payments')->find($p->id));
    }

    public function apply(object $original, array $data): void
    {
        DB::transaction(function () use ($original, $data) {
            DB::table('tenants')->where('id', $original->tenant_id)->lockForUpdate()->first();
            $p = DB::table('gateway_payments')->where('id', $original->id)->lockForUpdate()->firstOrFail();
            if (in_array($p->status, ['paid', 'review', 'refunded', 'partial_refund'])) {
                return;
            }$status = $data['status'] ?? '';
            if (in_array($status, ['EXPIRED', 'CANCELED'])) {
                DB::table('gateway_payments')->where('id', $p->id)->update(['status' => 'expired', 'updated_at' => now()]);
                if ($p->order_id) {
                    DB::table('sales_orders')->where('id', $p->order_id)->where('payment_status', 'pending')->update(['hold_locked' => false]);
                    app(StockReservations::class)->expire($p->order_id);
                }

                return;
            }
            if ($status !== 'COMPLETED') {
                return;
            }
            if ($p->purpose === 'subscription') {
                $snapshot = json_decode($p->snapshot, true);
                $s = DB::table('tenant_subscriptions')->where('tenant_id', $p->tenant_id)->first();
                if ($s?->subscription_plan_id !== $snapshot['before_plan_id'] || $s?->ends_at !== ($snapshot['before_ends_at'] ?? $s?->ends_at)) {
                    DB::table('gateway_payments')->where('id', $p->id)->update(['status' => 'review', 'paid_at' => now(), 'updated_at' => now()]);

                    return;
                }if ($snapshot['kind'] !== 'upgrade') {
                    $start = now($snapshot['timezone'] ?? 'UTC');
                    if ($s && $s->status === 'active' && $s->subscription_plan_id === $p->plan_id && $s->ends_at && now()->lt($s->ends_at)) {
                        $start = Carbon::parse($s->ends_at,'UTC')->setTimezone($snapshot['timezone'] ?? 'UTC');
                    }$snapshot['ends_at'] = \App\Domains\Subscription\SubscriptionPeriod::end($start, 1, $snapshot['period_unit'] ?? 'day', $snapshot['billing_days'] ?? 30, $snapshot['billing_anchor'] ?? null)->utc()->toDateTimeString();
                }
                DB::table('tenant_subscriptions')->updateOrInsert(['tenant_id' => $p->tenant_id], ['subscription_plan_id' => $p->plan_id, 'next_plan_id' => null, 'status' => 'active', 'ends_at' => $snapshot['ends_at'], 'billing_anchor' => $snapshot['billing_anchor'] ?? $s?->billing_anchor, 'created_at' => $s?->created_at ?? now(), 'updated_at' => now()]);
                if (! app(PlatformSettings::class)->sandbox($p->tenant_id)) {
                    $key = str_replace('-', '', $p->id);
                    $event = DB::table('platform_subscription_events')->insertGetId(['subscription_plan_id' => $p->plan_id, 'tenant_id' => $p->tenant_id, 'actor_id' => $snapshot['actor_id'], 'actor_name' => $snapshot['actor_name'], 'kind' => 'payment_verified', 'request_key' => $key, 'request_hash' => $p->request_hash, 'amount_minor' => $p->amount_minor, 'reference' => ($p->business_id === IPaymu::ACCOUNT ? 'IPAYMU-' : 'XENDIT-').$p->id, 'reference_hash' => hash('sha256', ($p->business_id === IPaymu::ACCOUNT ? 'ipaymu-' : 'xendit-').$p->id), 'before_snapshot' => json_encode($s), 'after_snapshot' => json_encode(['subscription_plan_id' => $p->plan_id, 'status' => 'active', 'ends_at' => $snapshot['ends_at'], 'plan_name' => $snapshot['plan_name'], 'unit_price_minor' => $snapshot['unit_price_minor'] ?? null, 'billing_days' => $snapshot['billing_days'] ?? null]), 'created_at' => now()]);
                    app(ReferralProgram::class)->accrue($event);
                }
            } else {
                $order = DB::table('sales_orders')->where('id', $p->order_id)->lockForUpdate()->firstOrFail();
                if ($order->status === 'cancelled' || ($p->business_id === IPaymu::ACCOUNT && ($order->payment_status !== 'pending' || $order->total_minor !== $p->amount_minor))) {
                    DB::table('gateway_payments')->where('id', $p->id)->update(['status' => 'review', 'paid_at' => now(), 'updated_at' => now()]);

                    return;
                }DB::table('order_payment_parts')->where('order_id', $order->id)->where('status', '!=', 'paid')->update(['status' => 'review', 'method' => 'qris_static', 'received_minor' => $p->amount_minor, 'updated_at' => now()]);
                DB::table('sales_orders')->where('id', $order->id)->update(['status' => 'awaiting_verification', 'hold_locked' => true, 'updated_at' => now()]);
                app(SplitPayments::class)->event($order->id, 'awaiting_verification', 'Pembayaran gateway terverifikasi; menunggu konfirmasi operasional kasir.');
            }
            DB::table('gateway_payments')->where('id', $p->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            app(PlatformSettings::class)->audit(null, 'gateway.payment_paid', ['id' => $p->id, 'tenant_id' => $p->tenant_id, 'purpose' => $p->purpose]);
        });
    }

    public function result(string $payment)
    {
        $p = DB::table('gateway_payments')->find($payment);
        abort_unless($p, 404);

        return response()->view('payment-result', ['payment' => $p])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function refundNotification(array $event)
    {
        $id = $event['data']['refund_id'] ?? '';
        abort_unless(is_string($id) && preg_match('/^rfd-[a-f0-9-]{36}$/D', $id), 422);
        $paymentId = $event['data']['payment_id'] ?? '';
        $p = DB::table('gateway_payments')->where('business_id', $event['business_id'])->where('snapshot->provider_payment_id', $paymentId)->firstOrFail();
        abort_if(app(PlatformSettings::class)->sandbox($p->tenant_id), 409);
        $refund = app(Xendit::class)->request('GET', '/v3/refunds/'.rawurlencode($id), [], $p->purpose === 'order' ? $p->business_id : null);
        abort_unless(($refund['refund_id'] ?? null) === $id && ($refund['payment_id'] ?? null) === $paymentId && ($refund['business_id'] ?? null) === $p->business_id && ($refund['currency'] ?? null) === 'IDR', 422, 'Refund tidak cocok dengan pembayaran.');
        $amount = CashAmounts::minor((string) ($refund['amount'] ?? 0));
        abort_unless($amount > 0 && $amount <= $p->amount_minor, 422, 'Nominal refund tidak valid.');
        DB::transaction(function () use ($p, $refund, $amount, $id) {
            $current = DB::table('gateway_payments')->where('id', $p->id)->lockForUpdate()->firstOrFail();
            $snapshot = json_decode($current->snapshot, true);
            $entry = ['status' => $refund['status'], 'amount_minor' => $amount];
            if (($snapshot['refunds'][$id] ?? null) === $entry) {
                return;
            }$snapshot['refunds'][$id] = $entry;
            $total = 0;
            foreach ($snapshot['refunds'] as $row) {
                if ($row['status'] === 'SUCCEEDED') {
                    $total += $row['amount_minor'];
                }
            }abort_if($total > $current->amount_minor, 422, 'Akumulasi refund melebihi pembayaran.');
            DB::table('gateway_payments')->where('id', $p->id)->update(['snapshot' => json_encode($snapshot), 'status' => $total === $current->amount_minor ? 'refunded' : ($total > 0 ? 'partial_refund' : $current->status), 'updated_at' => now()]);
            app(PlatformSettings::class)->audit(null, 'gateway.refund_status', ['payment_id' => $p->id, 'refund_id' => $id, 'status' => $refund['status'], 'amount_minor' => $amount]);
        });

        return response()->json(['received' => true, 'message' => 'Status refund provider tercatat. Rekonsiliasi pembukuan melalui detail pesanan atau riwayat langganan.']);
    }
}
