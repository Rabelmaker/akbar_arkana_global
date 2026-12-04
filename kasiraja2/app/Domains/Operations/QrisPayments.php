<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class QrisPayments
{
    private function publicOrder(string $token): object
    {
        $r = DB::table('customer_order_requests')->where('tracking_hash', hash('sha256', $token))->where('status', 'accepted')->firstOrFail();

        return DB::table('sales_orders')->where('merchant_id', $r->merchant_id)->where('id', $r->order_id)->firstOrFail();
    }

    public function summary(int $order): ?array
    {
        $attempt = DB::table('qris_payment_attempts')->where('order_id', $order)->orderByDesc('id')->first();

        return $attempt ? ['id' => $attempt->id, 'status' => $attempt->status, 'reason' => $attempt->reason] : null;
    }

    public function begin(Request $request, string $token)
    {
        $data = $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'expected_total_minor' => ['required', 'integer', 'min:1']]);
        $order = $this->publicOrder($token);

        return DB::transaction(function () use ($order, $data) {
            $branch = DB::table('merchants')->where('id', $order->merchant_id)->lockForUpdate()->firstOrFail();
            $current = DB::table('sales_orders')->where('id', $order->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->payment_status === 'pending' && $current->status !== 'cancelled', 409, 'Pesanan tidak dapat dibayar.');
            abort_unless((int) $current->total_minor === (int) $data['expected_total_minor'], 409, 'Total berubah. Periksa kembali total pesanan.');
            $previous = DB::table('qris_payment_attempts')->where('order_id', $order->id)->where('request_id', $data['request_id'])->first();
            if ($previous) {
                return response()->json(['id' => $previous->id, 'status' => $previous->status, 'reason' => $previous->reason]);
            }
            $existing = DB::table('qris_payment_attempts')->where('order_id', $order->id)->whereIn('status', ['awaiting_proof', 'review'])->orderByDesc('id')->first();
            if ($existing) {
                return response()->json($this->summary($order->id));
            }
            abort_unless($branch->qris_mode === 'manual', 422, 'Payment gateway belum tersedia. Hubungi kasir.');
            abort_unless($branch->payment_qr_key, 422, 'QRIS belum tersedia. Silakan bayar di kasir.');
            $path = null;
            foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
                $source = 'branch-payment-qr/'.$branch->id.'/'.$branch->payment_qr_key.'.'.$ext;
                if (Storage::disk('local')->exists($source)) {
                    $path = 'qris-targets/'.$branch->id.'/'.$branch->payment_qr_key.'.'.$ext;
                    if (! Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->copy($source, $path);
                    }
                    break;
                }
            }
            abort_unless($path, 422, 'QRIS belum tersedia. Hubungi kasir.');
            DB::table('qris_payment_attempts')->insert(['order_id' => $order->id, 'request_id' => $data['request_id'], 'qr_path' => $path, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

            return response()->json($this->summary($order->id));
        }, 3);
    }

    public function qr(string $token)
    {
        $order = $this->publicOrder($token);
        abort_unless($order->status !== 'cancelled' && $order->payment_status === 'pending', 404);
        $attempt = DB::table('qris_payment_attempts')->where('order_id', $order->id)->whereIn('status', ['awaiting_proof', 'review'])->orderByDesc('id')->firstOrFail();

        return $this->image($attempt->qr_path);
    }

    public function upload(Request $request, string $token)
    {
        $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'proof' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072', 'dimensions:max_width=4096,max_height=4096']]);
        $order = $this->publicOrder($token);
        $key = $request->input('request_id');
        $file = $request->file('proof');
        $hash = hash_file('sha256', $file->getRealPath());
        $path = 'qris-proofs/'.$order->merchant_id.'/'.Str::uuid().'.'.$file->extension();
        abort_unless(Storage::disk('local')->putFileAs(dirname($path), $file, basename($path)), 500);
        try {
            $result = DB::transaction(function () use ($order, $hash, $path, $key) {
                DB::table('merchants')->where('id', $order->merchant_id)->lockForUpdate()->firstOrFail();
                $current = DB::table('sales_orders')->where('id', $order->id)->lockForUpdate()->firstOrFail();
                abort_unless($current->status !== 'cancelled' && $current->payment_status === 'pending', 409, 'Pesanan sudah diproses.');
                $attempt = DB::table('qris_payment_attempts')->where('order_id', $order->id)->orderByDesc('id')->lockForUpdate()->firstOrFail();
                if ($attempt->upload_request_id === $key) {
                    abort_unless($attempt->proof_hash === $hash, 409, 'Kunci unggahan sudah digunakan untuk bukti lain.');

                    return false;
                }
                abort_unless($attempt->status === 'awaiting_proof', 409, 'Bukti sedang diperiksa. Tunggu hasil verifikasi.');
                DB::table('qris_payment_attempts')->where('id', $attempt->id)->update(['upload_request_id' => $key, 'proof_path' => $path, 'proof_hash' => $hash, 'status' => 'review', 'updated_at' => now('UTC')]);

                return true;
            }, 3);
            if (! $result) {
                Storage::disk('local')->delete($path);
            }
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json($this->summary($order->id));
    }

    public function proof(Request $request, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($request, $merchant);
        DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();
        $attempt = DB::table('qris_payment_attempts')->where('order_id', $order)->whereNotNull('proof_path')->orderByDesc('id')->firstOrFail();

        return $this->image($attempt->proof_path);
    }

    public function review(Request $request, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($request, $merchant);
        $data = $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'approve' => ['required', 'boolean'], 'reason' => ['nullable', 'required_if:approve,false', 'string', 'max:500']]);

        return DB::transaction(function () use ($request, $merchant, $order, $data) {
            app(CashAccess::class)->lock($request, $merchant);
            $record = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', json_encode([$data['approve'], $data['reason'] ?? null], JSON_THROW_ON_ERROR));
            $previous = DB::table('qris_payment_attempts')->where('order_id', $order)->where('review_request_id', $data['request_id'])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->review_hash, $hash), 409, 'Kunci verifikasi sudah digunakan untuk keputusan lain.');

                return response()->json(['id' => $previous->id, 'status' => $previous->status, 'reason' => $previous->reason]);
            }
            $attempt = DB::table('qris_payment_attempts')->where('order_id', $order)->orderByDesc('id')->lockForUpdate()->firstOrFail();
            abort_unless($attempt->status === 'review' && $record->payment_status === 'pending' && $record->status !== 'cancelled', 409, 'Bukti sudah diproses.');
            if ($data['approve']) {
                $pay = Request::create($request->path(), 'POST', ['request_id' => $data['request_id'], 'method' => 'qris_static']);
                $pay->setUserResolver(fn () => $request->user());
                $pay->setLaravelSession($request->session());
                app(PosSales::class)->pay($pay, $merchant, $order);
            }
            DB::table('qris_payment_attempts')->where('id', $attempt->id)->update(['review_request_id' => $data['request_id'], 'review_hash' => $hash, 'status' => $data['approve'] ? 'paid' : 'rejected', 'reason' => $data['approve'] ? null : $data['reason'], 'reviewed_by' => $request->user()->id, 'updated_at' => now('UTC')]);

            return response()->json($this->summary($order));
        }, 3);
    }

    private function image(?string $path)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}
