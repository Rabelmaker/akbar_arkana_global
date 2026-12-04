<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalePromotions
{
    public function active(int $merchant): Builder
    {

        return DB::table('sales_promotions')->when(! app(TenantEntitlements::class)->feature((int) DB::table('merchants')->where('id', $merchant)->value('tenant_id'), 'promotions'), fn ($q) => $q->whereRaw('1=0'))->where('merchant_id', $merchant)->where('issuance_mode', 'public')->whereNull('archived_at')->whereNull('deleted_at')->where('is_active', true)

            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhere('start_date', '<=', now('UTC')))

            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>', now('UTC')))

            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'));

    }

    public function calculate(int $merchant, int $subtotal, array $data, array $lines = []): array
    {
        $tenant = (int) DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        if (! app(TenantEntitlements::class)->feature($tenant, 'promotions')) {
            if (! empty($data['discount_id']) || ! empty($data['voucher_code']) || ! empty($data['reward_voucher_id'])) {
                throw ValidationException::withMessages(['promotion' => 'Promosi memerlukan paket Growth atau Pro.']);
            }

            return $this->combine($subtotal, []);
        }

        if (($data['promotion_mode'] ?? '') === 'none' && (! empty($data['reward_voucher_id']) || ! empty($data['discount_id']) || trim($data['voucher_code'] ?? '') !== '')) {
            throw ValidationException::withMessages(['promotion' => 'Pilihan tanpa promosi tidak dapat digabung dengan voucher atau diskon.']);
        }
        if (! empty($data['reward_voucher_id'])) {

            if (! empty($data['discount_id']) || trim($data['voucher_code'] ?? '') !== '') {

                throw ValidationException::withMessages(['promotion' => 'Gunakan satu promosi per pesanan.']);
            }

            return app(Loyalty::class)->quote($merchant, $subtotal, $data, $lines);

        }

        $id = $data['discount_id'] ?? null;

        $code = trim($data['voucher_code'] ?? '');

        if ($id !== null && $code !== '') {

            throw ValidationException::withMessages(['promotion' => 'Gunakan satu diskon atau satu voucher untuk setiap pesanan.']);
        }

        if ($id === null && $code === '') {

            if (($data['promotion_mode'] ?? 'auto') === 'none') {
                return $this->combine($subtotal, []);
            }

            $best = [];

            foreach ($this->active($merchant)->where('kind', 'discounts')->where('rules_version', 2)->orderBy('id')->get() as $candidate) {

                $quote = $this->productQuote($candidate, $lines);

                if (! $quote) {
                    continue;
                }

                $product = $quote['product_ids'][0];

                if (! isset($best[$product]) || $quote['discount_minor'] > $best[$product]['discount_minor']) {
                    $best[$product] = $quote;
                }

            }

            return $this->combine($subtotal, array_values($best));

        }

        $query = $this->active($merchant);

        $id !== null ? $query->where('kind', 'discounts')->where('id', $id)

            : $query->where('kind', 'vouchers')->where('code', strtoupper($code));

        $promotion = $query->first();

        if ($promotion === null) {

            throw ValidationException::withMessages(['promotion' => 'Promosi tidak tersedia, sudah berakhir, atau kuotanya habis.']);
        }

        if ((int) $promotion->rules_version === 2) {

            $quote = $this->productQuote($promotion, $lines);

            if (! $quote) {
                throw ValidationException::withMessages(['promotion' => 'Produk atau minimum pembelian belum memenuhi ketentuan promosi.']);
            }

            return $this->combine($subtotal, [$quote]);

        }

        $eligible = $subtotal;

        $ids = json_decode($promotion->product_ids ?? '[]', true, flags: JSON_THROW_ON_ERROR);

        if ($promotion->product_scope === 'selected') {

            $eligible = array_sum(array_map(fn ($line) => in_array((int) $line['product_id'], $ids, true) ? (int) $line['total_minor'] : 0, $lines));

            if ($eligible === 0) {

                throw ValidationException::withMessages(['promotion' => 'Tidak ada produk yang memenuhi cakupan promosi.']);
            }

        }

        if ($eligible < $promotion->min_purchase_minor) {

            throw ValidationException::withMessages(['promotion' => 'Subtotal belum memenuhi minimum pembelian promosi.']);
        }

        $discount = $promotion->type === 'percentage'

            ? intdiv($eligible * (int) $promotion->value_units, 10000) : (int) $promotion->value_units;

        $discount = min($eligible, $discount, $promotion->max_discount_minor === null ? $subtotal : (int) $promotion->max_discount_minor);

        return ['id' => $promotion->id, 'discount_minor' => $discount, 'total_minor' => $subtotal - $discount,

            'snapshot' => ['promotion_id' => $promotion->id, 'product_scope' => $promotion->product_scope, 'product_ids' => $ids, 'eligible_subtotal_minor' => $eligible, 'name' => $promotion->name, 'code' => $promotion->code, 'type' => $promotion->type,

                'value_units' => (int) $promotion->value_units, 'discount_minor' => $discount]];

    }

    public function productQuote(object $promotion, array $lines): ?array
    {

        $ids = json_decode($promotion->product_ids ?? '[]', true, flags: JSON_THROW_ON_ERROR);

        $eligible = 0;
        $discount = 0;
        $allocations = [];

        foreach ($lines as $index => $line) {

            if (! in_array((int) $line['product_id'], $ids, true)) {
                continue;
            }

            $unit = (int) $line['product_unit_minor'];
            $quantity = (int) $line['quantity'];

            $eligible += $unit * $quantity;

            $amount = min($unit, $promotion->type === 'percentage' ? intdiv($unit * (int) $promotion->value_units, 10000) : (int) $promotion->value_units) * $quantity;

            $allocations[] = ['line_index' => $index, 'discount_minor' => $amount];
            $discount += $amount;

        }

        if ($eligible <= 0 || $eligible < (int) $promotion->min_purchase_minor || $discount <= 0) {
            return null;
        }

        $cap = min($discount, $promotion->max_discount_minor ?? $discount);
        $remaining = $cap;

        foreach ($allocations as &$allocation) {
            $allocation['discount_minor'] = min($remaining, $allocation['discount_minor']);
            $remaining -= $allocation['discount_minor'];
        } unset($allocation);

        return ['promotion_id' => $promotion->id ?? null, 'name' => $promotion->name, 'code' => $promotion->code ?? null, 'type' => $promotion->type, 'value_units' => (int) $promotion->value_units, 'product_scope' => 'selected', 'product_ids' => $ids, 'eligible_subtotal_minor' => $eligible, 'discount_minor' => $cap, 'allocations' => $allocations];

    }

    private function combine(int $subtotal, array $quotes): array
    {

        $discount = array_sum(array_column($quotes, 'discount_minor'));

        $snapshot = count($quotes) === 1 ? $quotes[0] : ($quotes ? ['name' => implode(' · ', array_column($quotes, 'name')), 'discount_minor' => $discount, 'applied_promotions' => $quotes] : null);

        return ['id' => count($quotes) === 1 ? $quotes[0]['promotion_id'] : null, 'snapshot' => $snapshot, 'applied_promotions' => $quotes, 'discount_minor' => $discount, 'total_minor' => $subtotal - $discount];

    }

    public function record(int $order, array $result): void
    {

        $quotes = $result['applied_promotions'] ?? ($result['id'] ? [['promotion_id' => $result['id'], ...$result['snapshot']]] : []);

        foreach ($quotes as $quote) {

            if (empty($quote['promotion_id'])) {
                continue;
            }

            DB::table('sales_promotions')->where('id', $quote['promotion_id'])->increment('used_count');

            DB::table('sales_order_promotions')->insert(['order_id' => $order, 'promotion_id' => $quote['promotion_id'], 'snapshot' => json_encode($quote, JSON_THROW_ON_ERROR)]);

        }

    }
}
