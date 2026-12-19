<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class Loyalty
{
    public function rule(int $merchant): array
    {
        $tenant = (int) DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        if (! app(TenantEntitlements::class)->feature($tenant, 'loyalty')) {
            return ['enabled' => false, 'mode' => 'fixed', 'points' => 1, 'step_minor' => 1000000, 'minimum_minor' => 0];
        }
        $row = DB::table('loyalty_settings')->where('merchant_id', $merchant)->first();

        return $row ? ['enabled' => (bool) $row->enabled, 'mode' => $row->mode, 'points' => (int) $row->points, 'step_minor' => (int) $row->step_minor, 'minimum_minor' => (int) $row->minimum_minor] : ['enabled' => false, 'mode' => 'fixed', 'points' => 1, 'step_minor' => 1000000, 'minimum_minor' => 0];
    }

    public function customer(int $merchant, int $customer): object
    {
        return DB::table('customers')->where('merchant_id', $merchant)->where('id', $customer)->whereNull('deleted_at')->whereNull('archived_at')->firstOrFail();
    }

    public function account(int $merchant, int $customer): object
    {
        $record = $this->customer($merchant, $customer);
        $phone = CustomerPhone::normalize($record->phone);
        $matches = DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->where('id', '!=', $customer)->whereNull('deleted_at')->exists();
        abort_if($matches, 409, 'Nomor HP digunakan beberapa pelanggan. Pemilik toko perlu memperbaiki data terlebih dahulu.');
        $other = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('phone', $phone)->where('customer_id', '!=', $customer)->exists();
        abort_if($other, 409, 'Nomor ini memiliki akun poin. Hubungi pemilik toko untuk pemulihan data.');
        $row = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('customer_id', $customer)->lockForUpdate()->first();
        if (! $row) {
            $id = DB::table('loyalty_accounts')->insertGetId(['merchant_id' => $merchant, 'customer_id' => $customer, 'phone' => $phone, 'balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('loyalty_accounts')->where('id', $id)->first();
        }

        return $row;
    }

    public function entry(object $account, int $delta, string $event, string $key, string $note, ?int $user = null, ?int $order = null, ?int $voucher = null): void
    {
        if (DB::table('loyalty_entries')->where('event_key', $key)->exists()) {
            return;
        }
        $balance = (int) DB::table('loyalty_accounts')->where('id', $account->id)->value('balance') + $delta;
        abort_if(abs($balance) > 9000000000000000, 422, 'Batas poin terlampaui.');
        DB::table('loyalty_entries')->insert(['account_id' => $account->id, 'delta' => $delta, 'balance' => $balance, 'event' => $event, 'event_key' => $key, 'note' => $note, 'user_id' => $user, 'order_id' => $order, 'voucher_id' => $voucher, 'created_at' => now()]);
        DB::table('loyalty_accounts')->where('id', $account->id)->update(['balance' => $balance, 'updated_at' => now()]);
    }

    public function view(int $merchant, int $customer): array
    {
        $record = $this->customer($merchant, $customer);
        $account = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('customer_id', $customer)->first();
        $voucherQuery = DB::table('loyalty_vouchers')->where('account_id', $account->id ?? 0)->orderByDesc('id')->paginate(PageSize::get(), ['*'], 'voucher_page');
        $vouchers = $voucherQuery->getCollection()->map(fn ($v) => $this->voucherView($v))->all();

        return ['customer' => ['id' => $record->id, 'name' => $record->name, 'phone' => $record->phone, 'phone_normalized' => $record->phone_normalized], 'balance' => (int) ($account->balance ?? 0), 'registered' => $account !== null, 'vouchers' => $vouchers, 'voucher_page' => $voucherQuery->currentPage(), 'voucher_last' => $voucherQuery->lastPage(), 'rule' => $this->rule($merchant)];
    }

    public function voucherView(object $voucher): array
    {
        $terms = json_decode($voucher->terms, true, flags: JSON_THROW_ON_ERROR);

        return ['id' => $voucher->id, 'code' => $voucher->code, 'name' => $terms['name'], 'type' => $terms['type'], 'point_cost' => $voucher->point_cost, 'status' => $voucher->status === 'available' && $voucher->expires_at && CarbonImmutable::parse($voucher->expires_at, 'UTC')->lte(now()) ? 'expired' : $voucher->status, 'expires_at' => $voucher->expires_at, 'order_id' => $voucher->order_id, 'terms' => $terms];
    }

    public function rewards(int $merchant)
    {
        $rows = DB::table('sales_promotions')->where('merchant_id', $merchant)->where('issuance_mode', 'points')->where('kind', 'vouchers')->where('is_active', true)->whereNull('archived_at')->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', now()))->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', now()))->orderBy('point_cost')->orderBy('id')->get();
        $ids = $rows->where('type', 'free_product')->pluck('reward_product_id')->all();
        $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        $products = app(SaleCatalog::class)->available($tenant, $merchant)->whereIn('products.id', $ids)->get(['products.id', 'products.has_variants'])->keyBy('id');
        $variants = DB::table('product_variants')->whereIn('product_id', $ids)->where('is_active', true)->get(['id', 'product_id'])->keyBy('id');

        return $rows->filter(function ($r) use ($products, $variants) {
            if ($r->type !== 'free_product' || ! empty($r->gift_rules)) {
                return true;
            } $p = $products->get($r->reward_product_id);
            if (! $p) {
                return false;
            }

            return $p->has_variants ? $variants->get($r->reward_variant_id)?->product_id === $p->id : $r->reward_variant_id === null;
        })->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'type' => $r->type, 'point_cost' => $r->point_cost, 'valid_days' => $r->valid_days, 'value' => (int) $r->value_units / 100, 'reward_product_id' => $r->reward_product_id, 'reward_variant_id' => $r->reward_variant_id])->values();
    }

    public function redeem(int $merchant, int $customer, int $promotion, ?int $user): array
    {
        abort_unless($this->rule($merchant)['enabled'], 422, 'Program poin sedang tidak aktif.');
        $account = $this->account($merchant, $customer);
        abort_unless($this->rewards($merchant)->contains('id', $promotion), 422, 'Hadiah sudah tidak tersedia.');
        $reward = DB::table('sales_promotions')->where('id', $promotion)->where('merchant_id', $merchant)->firstOrFail();
        abort_if($account->balance < $reward->point_cost, 422, 'Poin pelanggan tidak mencukupi.');
        $terms = (array) $reward;
        unset($terms['created_at'],$terms['updated_at'],$terms['deleted_at']);
        $zone = DB::table('merchants')->where('id', $merchant)->value('timezone');
        $expires = $reward->valid_days === null ? null : CarbonImmutable::now($zone)->addDays($reward->valid_days)->utc();
        $id = DB::table('loyalty_vouchers')->insertGetId(['merchant_id' => $merchant, 'account_id' => $account->id, 'promotion_id' => $promotion, 'code' => 'PNT-'.strtoupper(bin2hex(random_bytes(8))), 'terms' => json_encode($terms, JSON_THROW_ON_ERROR), 'point_cost' => $reward->point_cost, 'expires_at' => $expires, 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        $this->entry($account, -$reward->point_cost, 'redeem', 'redeem:'.$id, 'Tukar hadiah '.$reward->name, $user, null, $id);

        return $this->voucherView(DB::table('loyalty_vouchers')->where('id', $id)->firstOrFail());
    }

    public function checkoutTerms(int $merchant, array $data): array
    {
        $voucher = DB::table('loyalty_vouchers')->where('merchant_id', $merchant)->where('id', $data['reward_voucher_id'])->lockForUpdate()->firstOrFail();
        $account = $this->account($merchant, (int) ($data['customer_id'] ?? 0));
        abort_unless($voucher->account_id === $account->id, 422, 'Voucher bukan milik pelanggan ini.');
        $this->usable($voucher, $account);

        return ['terms' => json_decode($voucher->terms, true, flags: JSON_THROW_ON_ERROR), 'voucher' => $voucher];
    }

    public function quote(int $merchant, int $subtotal, array $data, array $lines): array
    {
        $voucher = DB::table('loyalty_vouchers')->where('merchant_id', $merchant)->where('id', $data['reward_voucher_id'])->lockForUpdate()->firstOrFail();
        $account = $this->account($merchant, (int) ($data['customer_id'] ?? 0));
        abort_unless($voucher->account_id === $account->id, 422, 'Voucher bukan milik pelanggan ini.');
        $this->usable($voucher, $account);
        $terms = json_decode($voucher->terms, true, flags: JSON_THROW_ON_ERROR);
        if ((int) ($terms['rules_version'] ?? 1) >= 2 && $terms['type'] !== 'free_product') {
            $quote = app(SalePromotions::class)->productQuote((object) $terms, $lines);
            abort_unless($quote, 422, 'Produk atau minimum pembelian voucher belum terpenuhi.');

            return ['id' => null, 'discount_minor' => $quote['discount_minor'], 'total_minor' => $subtotal - $quote['discount_minor'], 'snapshot' => [...$quote, 'code' => $voucher->code, 'reward_voucher_id' => $voucher->id, 'terms' => $terms]];
        }
        $eligible = $subtotal;
        if ($terms['type'] === 'free_product') {
            $matches = array_filter($lines, fn ($l) => $l['product_id'] == $terms['reward_product_id'] && ($l['variant_id'] ?? null) == ($terms['reward_variant_id'] ?? null));
            abort_if(! $matches, 422, 'Tambahkan produk atau varian hadiah ke keranjang.');
            $units = array_map(fn ($l) => (int) $l['product_unit_minor'], $matches);
            $discount = min($units);
            $eligible = array_sum(array_map(fn ($l) => (int) ($terms['rules_version'] ?? 1) >= 2 ? (int) $l['product_unit_minor'] * (int) $l['quantity'] : (int) $l['total_minor'], $matches));
        } else {
            $ids = json_decode($terms['product_ids'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            if ($terms['product_scope'] === 'selected') {
                $eligible = array_sum(array_map(fn ($l) => in_array((int) $l['product_id'], $ids, true) ? (int) $l['total_minor'] : 0, $lines));
            }
            abort_if($eligible <= 0, 422, 'Tidak ada produk yang memenuhi ketentuan hadiah.');
            $discount = $terms['type'] === 'percentage' ? intdiv($eligible * (int) $terms['value_units'], 10000) : (int) $terms['value_units'];
            $discount = min($eligible, $discount, $terms['max_discount_minor'] ?? $eligible);
        }
        abort_if($eligible < $terms['min_purchase_minor'], 422, 'Minimum pembelian hadiah belum terpenuhi.');

        return ['id' => null, 'discount_minor' => $discount, 'total_minor' => $subtotal - $discount, 'snapshot' => ['name' => $terms['name'], 'code' => $voucher->code, 'type' => $terms['type'], 'discount_minor' => $discount, 'reward_voucher_id' => $voucher->id, 'point_cost' => $voucher->point_cost, 'terms' => $terms]];
    }

    private function usable(object $voucher, object $account, bool $reserved = false): void
    {
        abort_if($account->balance < 0, 422, 'Poin perlu dipulihkan sebelum voucher hadiah dapat digunakan.');
        abort_unless($voucher->status === ($reserved ? 'reserved' : 'available'), 409, 'Voucher sudah digunakan, dicadangkan, atau dibatalkan.');
        abort_if($voucher->expires_at && CarbonImmutable::parse($voucher->expires_at, 'UTC')->lte(now()), 422, 'Voucher hadiah sudah kedaluwarsa.');
    }

    public function reserve(int $merchant, int $voucher, int $order): void
    {
        DB::table('loyalty_vouchers')->where('merchant_id', $merchant)->where('id', $voucher)->where('status', 'available')->update(['status' => 'reserved', 'order_id' => $order, 'updated_at' => now()]);
    }

    public function paid(object $order, int $user): void
    {
        if ($order->reward_voucher_id) {
            $voucher = DB::table('loyalty_vouchers')->where('merchant_id', $order->merchant_id)->where('id', $order->reward_voucher_id)->lockForUpdate()->firstOrFail();
            $account = $this->account($order->merchant_id, (int) $order->customer_id);
            $this->usable($voucher, $account, true);
            abort_unless($voucher->order_id === $order->id, 409);
            DB::table('loyalty_vouchers')->where('id', $voucher->id)->update(['status' => 'used', 'updated_at' => now()]);
        }
        $rule = json_decode($order->loyalty_rule ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        if (! $rule || ! $rule['enabled'] || ! $order->customer_id || ($order->total_minor - $order->tax_minor) <= 0 || ($order->total_minor - $order->tax_minor) < $rule['minimum_minor']) {
            return;
        }
        $customer = DB::table('customers')->where('id', $order->customer_id)->where('merchant_id', $order->merchant_id)->whereNull('deleted_at')->whereNull('archived_at')->first();
        if (! $customer || ! CustomerPhone::normalize($customer->phone, false)) {
            return;
        }
        $points = $rule['mode'] === 'fixed' ? $rule['points'] : intdiv((int) ($order->total_minor - $order->tax_minor), $rule['step_minor']) * $rule['points'];
        if ($points) {
            $this->entry($this->account($order->merchant_id, $order->customer_id), $points, 'earn', 'earn:'.$order->id, 'Poin pesanan #'.$order->id, $user, $order->id);
        }
    }

    public function reverse(object $order, ?int $user): void
    {
        $earned = DB::table('loyalty_entries')->where('event_key', 'earn:'.$order->id)->first();
        if ($earned) {
            $account = DB::table('loyalty_accounts')->where('id', $earned->account_id)->lockForUpdate()->firstOrFail();
            $this->entry($account, -$earned->delta, 'refund', 'refund:'.$order->id, 'Koreksi refund #'.$order->id, $user, $order->id);
        }
        if ($order->reward_voucher_id) {
            DB::table('loyalty_vouchers')->where('merchant_id', $order->merchant_id)->where('id', $order->reward_voucher_id)->where('order_id', $order->id)->whereIn('status', ['reserved', 'used'])->update(['status' => 'available', 'order_id' => null, 'updated_at' => now()]);
        }
    }

    public function revoke(int $merchant, int $voucher, int $user, string $reason): array
    {
        $row = DB::table('loyalty_vouchers')->where('merchant_id', $merchant)->where('id', $voucher)->lockForUpdate()->firstOrFail();
        abort_unless($this->voucherView($row)['status'] === 'available', 409, 'Hanya voucher tersedia yang belum kedaluwarsa dapat dibatalkan.');
        $account = DB::table('loyalty_accounts')->where('id', $row->account_id)->lockForUpdate()->firstOrFail();
        $this->entry($account, $row->point_cost, 'revoke', 'revoke:'.$row->id, $reason, $user, null, $row->id);
        DB::table('loyalty_vouchers')->where('id', $row->id)->update(['status' => 'revoked', 'updated_at' => now()]);

        return ['revoked' => true];
    }
}
