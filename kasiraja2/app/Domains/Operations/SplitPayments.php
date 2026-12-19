<?php

namespace App\Domains\Operations;

use App\Domains\Platform\PlatformSettings;
use App\Events\OrderChanged;
use Brick\Math\BigInteger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SplitPayments
{
    public function readiness(iterable $lines): array
    {
        $total = 0;
        $ready = 0;
        foreach ($lines as $line) {
            $total += (int) data_get($line, 'quantity', 0);
            $ready += (int) data_get($line, 'ready_quantity', 0);
        }

        return ['ready_quantity' => $ready, 'quantity' => $total, 'all_ready' => $total > 0 && $ready === $total];
    }

    public function event(int $order, string $status, ?string $note = null, ?int $user = null): void
    {
        $eventId = DB::table('order_status_events')->insertGetId(['order_id' => $order, 'status' => $status, 'note' => $note, 'user_id' => $user, 'created_at' => now('UTC')]);
        $merchant = DB::table('sales_orders')->where('id', $order)->value('merchant_id');
        if (config('broadcasting.default') !== 'null') {
            OrderChanged::dispatch((int) $merchant, $order, $eventId);
        }
    }

    public function defaultPart(object $order): void
    {
        if (DB::table('order_payment_parts')->where('order_id', $order->id)->exists()) {
            return;
        }
        $this->insertPart($order->id, 1, (int) $order->total_minor, [], 'Tagihan penuh', $order);
    }

    private function insertPart(int $order, int $position, int $amount, array $items, string $label, ?object $legacy = null): int
    {
        $token = bin2hex(random_bytes(32));

        return DB::table('order_payment_parts')->insertGetId(['order_id' => $order, 'position' => $position, 'amount_minor' => $amount, 'items' => json_encode($items), 'label' => $label, 'status' => $legacy?->payment_status === 'paid' ? 'paid' : ($legacy?->payment_status === 'refunded' ? 'refunded' : 'pending'),
            'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'method' => $legacy?->paid_at ? $legacy->method : null, 'shift_id' => $legacy?->paid_shift_id, 'user_id' => $legacy?->paid_at ? $legacy->user_id : null, 'paid_at' => $legacy?->paid_at, 'received_minor' => $legacy?->received_minor, 'refunded_at' => $legacy?->payment_status === 'refunded' ? $legacy->reversed_at : null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    public function resolve(string $token): object
    {
        $o = DB::table('sales_orders')->where('public_hash', hash('sha256', $token))->firstOrFail();
        app(StockReservations::class)->expire($o->id);

        return DB::table('sales_orders')->where('id', $o->id)->firstOrFail();
    }

    public function track(Request $request, string $token)
    {
        $order = $this->resolve($token);

        return response()->json([...$this->view($order), 'customer_authenticated' => app(CustomerAccess::class)->current($request, $order->merchant_id) !== null])->header('Cache-Control', 'no-store');
    }

    public function view(object $order, ?int $onlyPart = null): array
    {
        $parts = DB::table('order_payment_parts')->where('order_id', $order->id)->when($onlyPart, fn ($q) => $q->where('id', $onlyPart))->orderBy('position')->get();
        $lines = DB::table('sales_order_lines')->where('order_id', $order->id)->orderBy('id')->get()->map(fn ($l) => ['product_id' => $l->product_id, 'variant_id' => $l->variant_id, 'id' => $l->id, 'ready_quantity' => in_array($order->status, ['ready', 'completed']) ? (int) $l->quantity : (int) $l->ready_quantity, 'is_gift' => (bool) $l->is_gift, 'discount_minor' => (int) $l->discount_minor, 'product_name' => $l->product_name, 'variant_name' => $l->variant_name, 'packaging_name' => $l->packaging_name, 'quantity' => (int) $l->quantity, 'unit_minor' => (int) $l->unit_minor, 'total_minor' => (int) $l->total_minor, 'addons' => json_decode($l->addons, true)]);
        if ($order->public_ciphertext) {
            $lines = $lines->map(fn ($l) => [...$l, 'gallery_url' => '/api/v1/self-order/'.Crypt::decryptString($order->public_ciphertext).'/gallery/'.$l['product_id']]);
        }
        $menu = DB::table('public_menu_links')->where('merchant_id', $order->merchant_id)->whereNull('revoked_at')->whereNull('deleted_at')->orderByDesc('default_slot')->orderBy('id')->first();
        $earned = (int) DB::table('loyalty_entries')->where('event_key', 'earn:'.$order->id)->value('delta');
        $balance = $order->customer_id ? (int) DB::table('loyalty_accounts')->where('merchant_id', $order->merchant_id)->where('customer_id', $order->customer_id)->value('balance') : null;

        return ['gateway_refund_status' => DB::table('gateway_payments')->where('order_id', $order->id)->whereIn('status', ['refunded', 'partial_refund'])->value('status'), 'sandbox' => app(PlatformSettings::class)->sandbox((int) DB::table('merchants')->where('id', $order->merchant_id)->value('tenant_id')), 'gateway_enabled' => DB::table('merchants')->where('id', $order->merchant_id)->where('qris_mode', 'gateway')->exists(), 'gateway_paid' => DB::table('gateway_payments')->where('order_id', $order->id)->whereIn('status', ['paid', 'partial_refund'])->exists(), 'merchant_id' => (int) $order->merchant_id, 'menu_url' => $menu ? url('/menu/'.Crypt::decryptString($menu->token_ciphertext)) : null, 'id' => $order->id, 'origin' => $order->origin, 'customer_name' => $onlyPart ? null : $order->customer_name, 'customer_id' => $onlyPart ? null : $order->customer_id, 'customer_phone' => null, 'table_name' => $order->table_name, 'fulfillment' => $order->fulfillment,
            'status' => $order->status, 'payment_status' => $order->payment_status, 'method' => $order->method, 'cashier_name' => $order->cashier_name, 'created_at' => $order->created_at, 'paid_at' => $order->paid_at, 'notes' => $onlyPart ? null : $order->notes,
            'subtotal_minor' => (int) ($order->subtotal_minor ?? $order->total_minor), 'discount_minor' => (int) $order->discount_minor, 'tax_minor' => (int) $order->tax_minor, 'tax_rate_bps' => (int) $order->tax_rate_bps, 'total_minor' => (int) $order->total_minor,
            'received_minor' => $order->received_minor, 'change_minor' => $order->method === 'cash' ? max(0, (int) $order->received_minor - $order->total_minor) : 0, 'points_earned' => $earned, 'points_balance' => $onlyPart ? null : $balance,
            'split_mode' => $order->split_mode, 'reservation_deadline' => $order->reservation_deadline, 'hold_locked' => (bool) $order->hold_locked, 'promotion' => $order->promotion_snapshot ? json_decode($order->promotion_snapshot, true) : null,
            'tracking_url' => ! $onlyPart && $order->public_ciphertext ? url('/self-order/'.Crypt::decryptString($order->public_ciphertext)) : null,
            'bill_url' => ! $onlyPart && $order->paid_at ? ($order->public_ciphertext ? '/self-bill/'.Crypt::decryptString($order->public_ciphertext) : '/bills/'.$order->merchant_id.'/'.$order->id) : null,
            'preparation' => $this->readiness($lines), 'lines' => $lines, 'parts' => $parts->map(fn ($p) => ['id' => $p->id, 'position' => $p->position, 'label' => $p->label, 'amount_minor' => (int) $p->amount_minor, 'status' => $p->status, 'items' => json_decode($p->items ?? '[]', true), 'method' => $p->method, 'reason' => $p->reason, 'received_minor' => $p->received_minor, 'paid_at' => $p->paid_at, 'payment_url' => url('/pay-part/'.Crypt::decryptString($p->token_ciphertext)), 'token' => Crypt::decryptString($p->token_ciphertext), 'has_qr' => (bool) $p->qr_path, 'has_proof' => (bool) $p->proof_path]),
            'events' => DB::table('order_status_events')->where('order_id', $order->id)->orderBy('id')->get(['status', 'note', 'created_at'])];
    }

    private function action(Request $request, int $order, string $operation, array $payload, callable $callback)
    {
        $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY]]);
        app(StockReservations::class)->expire($order);

        return DB::transaction(function () use ($request, $order, $operation, $payload, $callback) {
            $record = DB::table('sales_orders')->where('id', $order)->firstOrFail();
            DB::table('merchants')->where('id', $record->merchant_id)->lockForUpdate()->firstOrFail();
            $record = DB::table('sales_orders')->where('id', $order)->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', json_encode([$operation, $payload], JSON_THROW_ON_ERROR));
            $old = DB::table('order_payment_actions')->where('order_id', $order)->where('request_id', $request->input('request_id'))->first();
            if ($old) {
                abort_unless(hash_equals($old->hash, $hash), 409, 'Kunci tindakan sudah digunakan untuk data lain.');

                return response()->json(json_decode($old->response, true));
            }
            $result = $callback($record);
            DB::table('order_payment_actions')->insert(['order_id' => $order, 'request_id' => $request->input('request_id'), 'hash' => $hash, 'response' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now('UTC')]);

            return response()->json($result);
        }, 3);
    }

    private function payable(object $o): void
    {
        abort_unless($o->payment_status === 'pending' && $o->status !== 'cancelled', 409, 'Pesanan sudah dibayar atau dibatalkan.');
        abort_if($o->stock_pending && ! $o->hold_locked && now('UTC')->gte($o->reservation_deadline), 409, 'Batas pembayaran berakhir. Buat pesanan baru.');
    }

    public function splitPublic(Request $r, string $token)
    {
        $o = $this->resolve($token);

        return $this->split($r, $o->id);
    }

    public function splitStaff(Request $r, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($r, $merchant);
        DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();

        return $this->split($r, $order);
    }

    private function split(Request $r, int $order)
    {
        $merchantId = DB::table('sales_orders')->where('id', $order)->value('merchant_id');
        abort_if(DB::table('merchants')->where('id', $merchantId)->where('qris_mode', 'gateway')->exists(), 409, 'Gateway menggunakan pembayaran tagihan penuh.');
        abort_if(DB::table('gateway_payments')->where('order_id', $order)->whereIn('status', ['created', 'pending', 'paid'])->exists(), 409, 'Tagihan gateway tidak dapat diubah.');
        $data = $r->validate(['mode' => ['required', 'in:full,amount,items'], 'parts' => ['required', 'array', 'list', 'min:1', 'max:20'], 'parts.*' => ['array:label,amount_minor,items'], 'parts.*.label' => ['required', 'string', 'max:80'], 'parts.*.amount_minor' => ['nullable', 'integer', 'min:1', 'max:'.CashAmounts::MAX_MINOR],
            'parts.*.items' => ['sometimes', 'array', 'list', 'max:50'], 'parts.*.items.*' => ['array:line_id,quantity'], 'parts.*.items.*.line_id' => ['required', 'integer'], 'parts.*.items.*.quantity' => ['required', 'integer', 'min:1', 'max:999']]);

        return $this->action($r, $order, 'split', $data, function ($o) use ($data) {
            $this->payable($o);
            abort_if(DB::table('order_payment_parts')->where('order_id', $o->id)->where(fn ($q) => $q->whereNotNull('proof_path')->orWhereNotNull('paid_at'))->exists(), 409, 'Pembagian tidak dapat diubah setelah ada bukti atau pembayaran.');
            $parts = $data['parts'];
            $amounts = [];
            if ($data['mode'] === 'full') {
                abort_unless(count($parts) === 1, 422, 'Pembayaran penuh memakai satu bagian.');
                $amounts = [(int) $o->total_minor];
            } elseif ($data['mode'] === 'amount') {
                $amounts = array_map(fn ($p) => (int) ($p['amount_minor'] ?? 0), $parts);
                abort_unless(min($amounts) > 0 && array_sum($amounts) === (int) $o->total_minor, 422, 'Jumlah seluruh bagian harus tepat sama dengan total tagihan.');
            } else {
                $lines = DB::table('sales_order_lines')->where('order_id', $o->id)->orderBy('id')->get()->keyBy('id');
                $assigned = [];
                $weights = [];
                foreach ($parts as $p) {
                    $weight = 0;
                    foreach ($p['items'] ?? [] as $item) {
                        $l = $lines->get($item['line_id']);
                        abort_unless($l, 422, 'Item bukan milik pesanan ini.');
                        $assigned[$l->id] = ($assigned[$l->id] ?? 0) + $item['quantity'];
                        $weight += $l->unit_minor * $item['quantity'];
                    }abort_unless($weight > 0, 422, 'Setiap bagian harus memiliki item.');
                    $weights[] = $weight;
                }
                foreach ($lines as $l) {
                    abort_unless(($assigned[$l->id] ?? 0) === $l->quantity, 422, 'Semua porsi harus dibagi tepat satu kali.');
                }
                // Allocate net item values after discounts, then tax, preserving exact totals.
                $discountWeights = $weights;
                $promo = $o->promotion_snapshot ? json_decode($o->promotion_snapshot, true) : null;
                $applied = $promo['applied_promotions'] ?? [$promo];
                $hasAllocations = $promo && isset($applied[0]['allocations']);
                if ($o->discount_minor > 0 && $hasAllocations) {
                    $cuts = array_fill(0, count($parts), 0);
                    $ordered = $lines->values();
                    foreach ($applied as $promotion) {
                        foreach ($promotion['allocations'] as $allocation) {
                            $target = $ordered->get($allocation['line_index']);
                            abort_unless($target, 422, 'Alokasi potongan tidak valid.');
                            $portions = array_fill(0, count($parts), 0);
                            foreach ($parts as $i => $part) {
                                foreach ($part['items'] ?? [] as $item) {
                                    if ($item['line_id'] == $target->id) {
                                        $portions[$i] += $item['quantity'];
                                    }
                                }
                            }
                            foreach ($this->allocate((int) $allocation['discount_minor'], $portions) as $i => $cut) {
                                $cuts[$i] += $cut;
                            }
                        }
                    }
                    foreach ($discountWeights as $i => $weight) {
                        $discountWeights[$i] = $weight - $cuts[$i];
                    }
                } elseif ($o->discount_minor > 0) {
                    $eligible = [];
                    $terms = $promo['terms'] ?? $promo;
                    $ids = $terms['product_ids'] ?? [];
                    if (is_string($ids)) {
                        $ids = json_decode($ids, true) ?? [];
                    }
                    foreach ($parts as $idx => $p) {
                        $eligible[$idx] = 0;
                        foreach ($p['items'] ?? [] as $item) {
                            $l = $lines->get($item['line_id']);
                            $match = ($terms['product_scope'] ?? 'all') === 'all' || in_array((int) $l->product_id, $ids, true);
                            if (($terms['type'] ?? '') === 'free_product') {
                                $match = $l->product_id == ($terms['reward_product_id'] ?? null) && $l->variant_id == ($terms['reward_variant_id'] ?? null);
                            }if ($match) {
                                $eligible[$idx] += $l->unit_minor * $item['quantity'];
                            }
                        }
                    }
                    if (($terms['type'] ?? '') === 'free_product') {
                        $target = $lines->filter(fn ($l) => $l->product_id == ($terms['reward_product_id'] ?? null) && $l->variant_id == ($terms['reward_variant_id'] ?? null))->sortBy('product_unit_minor')->first();
                        $eligible = array_fill(0, count($parts), 0);
                        foreach ($parts as $idx => $p) {
                            foreach ($p['items'] ?? [] as $item) {
                                if ($target && $item['line_id'] == $target->id) {
                                    $eligible[$idx] = 1;
                                    break 2;
                                }
                            }
                        }
                    }
                    $cuts = $this->allocate((int) $o->discount_minor, array_sum($eligible) > 0 ? $eligible : $weights);
                    foreach ($discountWeights as $i => $w) {
                        $discountWeights[$i] = max(0, $w - $cuts[$i]);
                    }
                }
                $tax = $this->allocate((int) $o->tax_minor, $discountWeights);
                foreach ($discountWeights as $i => $w) {
                    $amounts[$i] = $w + $tax[$i];
                }
            }
            abort_unless(array_sum($amounts) === (int) $o->total_minor, 422, 'Pembagian tagihan tidak sesuai total.');
            DB::table('order_payment_parts')->where('order_id', $o->id)->delete();
            foreach ($parts as $i => $p) {
                $this->insertPart($o->id, $i + 1, $amounts[$i], $data['mode'] === 'items' ? ($p['items'] ?? []) : [], $p['label']);
            }
            DB::table('sales_orders')->where('id', $o->id)->update(['split_mode' => $data['mode'], 'updated_at' => now('UTC')]);

            return $this->view(DB::table('sales_orders')->where('id', $o->id)->firstOrFail());
        });
    }

    private function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $result = array_fill(0, count($weights), 0);
        if (! $total) {
            return $result;
        }abort_unless($sum > 0, 422, 'Nilai pembagian tidak valid.');
        $rest = [];
        foreach ($weights as $i => $w) {
            $div = BigInteger::of($total)->multipliedBy($w)->quotientAndRemainder($sum);
            $result[$i] = $div[0]->toInt();
            $rest[$i] = $div[1]->toInt();
        }
        $left = $total - array_sum($result);
        arsort($rest, SORT_NUMERIC);
        foreach (array_keys($rest) as $i) {
            if (! $left--) {
                break;
            }$result[$i]++;
        }

        return $result;
    }

    public function part(Request $request, string $token)
    {
        $part = DB::table('order_payment_parts')->where('token_hash', hash('sha256', $token))->firstOrFail();
        app(StockReservations::class)->expire($part->order_id);
        $o = DB::table('sales_orders')->where('id', $part->order_id)->firstOrFail();

        return response()->json([...$this->view($o, $part->id), 'customer_authenticated' => app(CustomerAccess::class)->current($request, $o->merchant_id) !== null])->header('Cache-Control', 'no-store');
    }

    public function begin(Request $r, string $token)
    {
        $p = DB::table('order_payment_parts')->where('token_hash', hash('sha256', $token))->firstOrFail();
        $data = $r->validate(['expected_amount_minor' => ['required', 'integer', 'min:1']]);

        return $this->action($r, $p->order_id, 'begin:'.$p->id, $data, function ($o) use ($p, $data) {
            $this->payable($o);
            $p = DB::table('order_payment_parts')->where('id', $p->id)->firstOrFail();
            abort_unless(in_array($p->status, ['pending', 'rejected']), 409, 'Pembayaran bagian sudah diproses.');
            abort_unless((int) $p->amount_minor === (int) $data['expected_amount_minor'], 409, 'Nominal bagian berubah.');
            $b = DB::table('merchants')->where('id', $o->merchant_id)->firstOrFail();
            abort_unless($b->qris_mode === 'manual' && $b->payment_qr_key, 422, 'QRIS belum tersedia. Hubungi kasir.');
            $path = $p->qr_path;
            if (! $path) {
                foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
                    $source = 'branch-payment-qr/'.$b->id.'/'.$b->payment_qr_key.'.'.$ext;
                    if (Storage::disk('local')->exists($source)) {
                        $path = 'qris-targets/'.$b->id.'/'.$b->payment_qr_key.'.'.$ext;
                        if (! Storage::disk('local')->exists($path)) {
                            Storage::disk('local')->copy($source, $path);
                        }break;
                    }
                }
            }
            abort_unless($path && Storage::disk('local')->exists($path), 422, 'QRIS belum tersedia. Minta kasir mengunggah QRIS toko.');
            DB::table('order_payment_parts')->where('id', $p->id)->update(['qr_path' => $path, 'status' => 'pending', 'reason' => null, 'updated_at' => now()]);

            return $this->view($o, $p->id);
        });
    }

    public function upload(Request $r, string $token)
    {
        $r->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'proof' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072', 'dimensions:max_width=4096,max_height=4096']]);
        $p = DB::table('order_payment_parts')->where('token_hash', hash('sha256', $token))->firstOrFail();
        $file = $r->file('proof');
        $hash = hash_file('sha256', $file->getRealPath());
        $path = 'qris-proofs/parts/'.Str::uuid().'.'.$file->extension();
        abort_unless(Storage::disk('local')->putFileAs(dirname($path), $file, basename($path)), 503, 'Bukti belum tersimpan. Coba lagi.');
        try {
            $response = $this->action($r, $p->order_id, 'upload:'.$p->id, ['hash' => $hash], function ($o) use ($p, $hash, $path) {
                $this->payable($o);
                $current = DB::table('order_payment_parts')->where('id', $p->id)->firstOrFail();
                abort_unless(in_array($current->status, ['pending', 'rejected']) && $current->qr_path, 409, 'Buka QRIS terlebih dahulu atau tunggu verifikasi.');
                DB::table('order_payment_parts')->where('id', $p->id)->update(['proof_path' => $path, 'proof_hash' => $hash, 'status' => 'review', 'reason' => null, 'updated_at' => now()]);
                DB::table('sales_orders')->where('id', $o->id)->update(['hold_locked' => true, 'status' => 'awaiting_verification', 'updated_at' => now()]);
                $this->event($o->id, 'awaiting_verification', 'Bukti bagian '.$p->position.' dikirim.');

                return $this->view(DB::table('sales_orders')->where('id', $o->id)->firstOrFail(), $p->id);
            });
            if (DB::table('order_payment_parts')->where('id', $p->id)->value('proof_path') !== $path) {
                Storage::disk('local')->delete($path);
            }

            return $response;
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function image(string $token)
    {
        $p = DB::table('order_payment_parts')->where('token_hash', hash('sha256', $token))->firstOrFail();
        $o = DB::table('sales_orders')->where('id', $p->order_id)->firstOrFail();
        $this->payable($o);
        abort_unless($p->qr_path, 404);

        return $this->file($p->qr_path);
    }

    private function file(?string $path)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function proof(Request $r, int $merchant, int $order, int $part)
    {
        app(CashAccess::class)->merchant($r, $merchant);
        DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();

        return $this->file(DB::table('order_payment_parts')->where('order_id', $order)->where('id', $part)->firstOrFail()->proof_path);
    }

    public function pay(Request $r, int $merchant, int $order, int $part)
    {
        app(CashAccess::class)->merchant($r, $merchant);
        DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();
        abort_if(DB::table('gateway_payments')->where('order_id', $order)->where('status', 'partial_refund')->exists(), 409, 'Refund sebagian memerlukan rekonsiliasi administrator sebelum konfirmasi.');
        $gatewayPaid = DB::table('gateway_payments')->where('order_id', $order)->whereIn('status', ['paid', 'partial_refund'])->exists();
        abort_if($gatewayPaid && $r->input('approve') === false, 409, 'Pembayaran gateway sudah diverifikasi. Refund dilakukan melalui Xendit.');
        if ($gatewayPaid) {
            $r->merge(['method' => 'qris_static']);
        }
        $data = $r->validate(['method' => ['required', 'in:cash,transfer,qris_static'], 'received_amount' => ['nullable', CashAmounts::RULE], 'approve' => ['sometimes', 'boolean'], 'reason' => ['nullable', 'string', 'max:500']]);

        return $this->action($r, $order, 'pay:'.$part, [...$data, 'actor' => $r->user()->id], function ($o) use ($r, $data, $part) {
            $this->payable($o);
            $p = DB::table('order_payment_parts')->where('order_id', $o->id)->where('id', $part)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($p->status, ['pending', 'review', 'rejected']), 409, 'Bagian sudah dibayar.');
            if (array_key_exists('approve', $data) && ! $data['approve']) {
                abort_unless($p->status === 'review' && trim($data['reason'] ?? ''), 422, 'Alasan penolakan wajib diisi.');
                DB::table('order_payment_parts')->where('id', $p->id)->update(['status' => 'rejected', 'reason' => $data['reason'], 'updated_at' => now()]);
                $this->event($o->id, 'proof_rejected', $data['reason'], $r->user()->id);

                return $this->view($o);
            }
            if ($o->origin === 'public' && $p->amount_minor > 0) {
                abort_unless($data['method'] === 'qris_static' && $p->status === 'review', 409, 'Pembayaran mandiri memerlukan bukti QRIS.');
            }
            $shift = DB::table('cashier_shifts')->where('merchant_id', $o->merchant_id)->where('active_user_id', $r->user()->id)->first();
            abort_unless($shift, 409, 'Buka shift kasir terlebih dahulu.');
            $received = $data['method'] === 'cash' ? (isset($data['received_amount']) ? CashAmounts::minor($data['received_amount']) : 0) : (int) $p->amount_minor;
            abort_if($received < $p->amount_minor, 422, 'Uang diterima tidak mencukupi bagian tagihan.');
            DB::table('order_payment_parts')->where('id', $p->id)->update(['status' => 'paid', 'method' => $data['method'], 'shift_id' => $shift->id, 'user_id' => $r->user()->id, 'received_minor' => $received, 'paid_at' => now('UTC'), 'updated_at' => now()]);
            $p->method = $data['method'];
            $this->entry($o, $p, $r, $shift->id, 'sale');
            DB::table('sales_orders')->where('id', $o->id)->update(['hold_locked' => true]);
            $remaining = DB::table('order_payment_parts')->where('order_id', $o->id)->where('status', '!=', 'paid')->exists();
            if (! $remaining) {
                app(StockReservations::class)->consume($o, $r->user()->id);
                app(Loyalty::class)->paid($o, $r->user()->id);
                $methods = DB::table('order_payment_parts')->where('order_id', $o->id)->distinct()->pluck('method');
                $bill = $o->bill_snapshot ? json_decode($o->bill_snapshot, true) : null;
                if ($bill) {
                    $bill['points_earned'] = (int) DB::table('loyalty_entries')->where('event_key', 'earn:'.$o->id)->value('delta');
                    $bill['points_balance'] = $o->customer_id ? (int) DB::table('loyalty_accounts')->where('customer_id', $o->customer_id)->value('balance') : null;
                }
                DB::table('sales_orders')->where('id', $o->id)->update(['status' => 'queued', 'payment_status' => 'paid', 'paid_at' => now('UTC'), 'paid_shift_id' => $shift->id, 'method' => $methods->count() > 1 ? 'mixed' : $methods->first(), 'received_minor' => DB::table('order_payment_parts')->where('order_id', $o->id)->sum('received_minor'), 'cashier_name' => $r->user()->name, 'bill_snapshot' => $bill ? json_encode($bill) : null, 'updated_at' => now()]);
                $this->event($o->id, 'queued', 'Semua pembayaran terverifikasi; pesanan masuk antrean.', $r->user()->id);
            } else {
                $this->event($o->id, 'part_paid', 'Bagian '.$p->position.' sudah dibayar.', $r->user()->id);
            }
            app(CashLedger::class)->checkBalance($shift->id);

            return $this->view(DB::table('sales_orders')->where('id', $o->id)->firstOrFail());
        });
    }

    private function entry(object $o, object $p, Request $r, int $shift, string $source): void
    {
        if (! $p->amount_minor) {
            return;
        }DB::table('cashflow_entries')->insert(['merchant_id' => $o->merchant_id, 'shift_id' => $shift, 'user_id' => $r->user()->id, 'user_name' => $r->user()->name, 'order_id' => $o->id, 'payment_part_id' => $p->id, 'event_key' => 'part:'.$p->id.':'.$source, 'source' => $source, 'title' => ($source === 'sale' ? 'Pembayaran' : 'Refund').' #'.$o->id.' / '.$p->label, 'direction' => $source === 'sale' ? 'in' : 'out', 'method' => $p->method, 'category' => 'other', 'amount_minor' => $p->amount_minor, 'occurred_at' => now('UTC'), 'created_at' => now('UTC'), 'request_id' => bin2hex(random_bytes(16)), 'request_hash' => hash('sha256', $p->id.':'.$source)]);
    }

    public function refund(Request $r, int $merchant, int $order)
    {
        abort_if(DB::table('gateway_payments')->where('order_id', $order)->whereIn('status', ['paid', 'review', 'partial_refund'])->exists(), 409, 'Refund gateway harus dilakukan melalui Xendit, lalu direkonsiliasi.');
        app(CashAccess::class)->merchant($r, $merchant, 'merchant.settings.manage');
        DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();
        $data = $r->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->action($r, $order, 'refund', [...$data, 'actor' => $r->user()->id], function ($o) use ($r, $data) {
            abort_if($o->status === 'cancelled', 409, 'Pesanan sudah dibatalkan.');
            $paid = DB::table('order_payment_parts')->where('order_id', $o->id)->where('status', 'paid')->get();
            if ($paid->count()) {
                $shift = DB::table('cashier_shifts')->where('merchant_id', $o->merchant_id)->where('active_user_id', $r->user()->id)->first();
                abort_unless($shift, 409, 'Buka shift kasir terlebih dahulu.');
                foreach ($paid as $p) {
                    $this->entry($o, $p, $r, $shift->id, 'refund');
                }app(CashLedger::class)->checkBalance($shift->id);
            }
            app(Loyalty::class)->reverse($o, $r->user()->id);
            if ($o->stock_pending) {
                DB::table('stock_reservations')->where('order_id', $o->id)->delete();
            } else {
                app(SaleStock::class)->apply($o->merchant_id, $r->user()->id, $o->id, json_decode($o->stock_snapshot, true), true);
            }
            DB::table('order_payment_parts')->where('order_id', $o->id)->update(['status' => 'void', 'updated_at' => now()]);
            if ($paid->count()) {
                DB::table('order_payment_parts')->whereIn('id', $paid->pluck('id'))->update(['status' => 'refunded', 'refunded_at' => now('UTC')]);
            }
            DB::table('sales_orders')->where('id', $o->id)->update(['stock_pending' => false, 'status' => 'cancelled', 'payment_status' => $paid->count() ? 'refunded' : 'pending', 'reversal_reason' => $data['reason'], 'reversed_by_name' => $r->user()->name, 'reversed_at' => now('UTC'), 'updated_at' => now()]);
            $this->event($o->id, 'cancelled', $data['reason'], $r->user()->id);

            return $this->view(DB::table('sales_orders')->where('id', $o->id)->firstOrFail());
        });
    }
}
