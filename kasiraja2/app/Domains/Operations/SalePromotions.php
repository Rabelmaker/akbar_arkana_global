<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalePromotions
{
    public function forSale(int $merchant, array &$sale, array $data, string $fulfillment): array
    {
        return app(VoucherGifts::class)->apply($merchant, $sale, $data, $fulfillment) ?? $this->calculate($merchant, $sale['total'], $data, $sale['lines']);
    }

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
            $quotes = [];
            foreach ($this->active($merchant)->where('kind', 'discounts')->whereIn('rules_version', [2, 3])->orderBy('id')->get() as $candidate) {
                $quote = $this->productQuote($candidate, $lines);
                if (! $quote) {
                    continue;
                }$quotes[$candidate->id] = $quote;
                foreach ($quote['allocations'] as $allocation) {
                    $index = $allocation['line_index'];
                    if (! isset($best[$index]) || $allocation['discount_minor'] > $best[$index]['discount_minor']) {
                        $best[$index] = [...$allocation, 'promotion_id' => $candidate->id];
                    }
                }
            }
            $applied = [];
            foreach ($quotes as $id => $quote) {
                $allocations = array_values(array_filter($best, fn ($a) => $a['promotion_id'] == $id));
                $amount = array_sum(array_column($allocations, 'discount_minor'));
                if ($amount > 0) {
                    $applied[] = [...$quote, 'allocations' => $allocations, 'discount_minor' => $amount];
                }
            }

            return $this->combine($subtotal, $applied);
        }

        $query = $this->active($merchant);

        $id !== null ? $query->where('kind', 'discounts')->where('id', $id)

            : $query->where('kind', 'vouchers')->where('code', strtoupper($code));

        $promotion = $query->first();

        if ($promotion === null) {

            throw ValidationException::withMessages(['promotion' => 'Promosi tidak tersedia, sudah berakhir, atau kuotanya habis.']);
        }

        if ((int) $promotion->rules_version >= 2) {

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

            if ($promotion->product_scope !== 'all' && ! in_array((int) $line['product_id'], $ids, true)) {
                continue;
            }

            $unit = (int) ($line['product_unit_minor'] ?? $line['unit_minor']);
            $quantity = (int) $line['quantity'];

            $eligible += $unit * $quantity;

            $amount = min($unit, $promotion->type === 'percentage' ? intdiv($unit * (int) $promotion->value_units, 10000) : (int) $promotion->value_units) * $quantity;

            $allocations[] = ['line_index' => $index, 'discount_minor' => $amount];
            $discount += $amount;

        }

        if ($eligible <= 0 || $eligible < (int) $promotion->min_purchase_minor || $discount <= 0) {
            return null;
        }

        if (($promotion->rules_version ?? 2) >= 3 && $promotion->type !== 'percentage') {
            $discount = min($eligible, (int) $promotion->value_units);
        }
        $cap = min($discount, $promotion->max_discount_minor ?? $discount);
        $remaining = $cap;

        foreach ($allocations as &$allocation) {
            $allocation['discount_minor'] = min($remaining, $allocation['discount_minor']);
            $remaining -= $allocation['discount_minor'];
        } unset($allocation);

        return ['promotion_id' => $promotion->id ?? null, 'name' => $promotion->name, 'code' => $promotion->code ?? null, 'type' => $promotion->type, 'value_units' => (int) $promotion->value_units, 'minimum_minor' => (int) $promotion->min_purchase_minor, 'maximum_minor' => $promotion->max_discount_minor, 'ends_at' => $promotion->end_date, 'product_scope' => $promotion->product_scope, 'product_ids' => $ids, 'eligible_subtotal_minor' => $eligible, 'discount_minor' => $cap, 'allocations' => $allocations];

    }

    private function combine(int $subtotal, array $quotes): array
    {

        $discount = array_sum(array_column($quotes, 'discount_minor'));

        $snapshot = count($quotes) === 1 ? $quotes[0] : ($quotes ? ['name' => implode(' · ', array_column($quotes, 'name')), 'discount_minor' => $discount, 'applied_promotions' => $quotes] : null);

        return ['id' => count($quotes) === 1 ? $quotes[0]['promotion_id'] : null, 'snapshot' => $snapshot, 'applied_promotions' => $quotes, 'discount_minor' => $discount, 'total_minor' => $subtotal - $discount];

    }

    public function offers(int $merchant, array $lines): array
    {
        return $this->active($merchant)->where('kind', 'discounts')->whereIn('rules_version', [2, 3])->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'product_scope' => $p->product_scope, 'minimum_minor' => (int) $p->min_purchase_minor, 'maximum_minor' => $p->max_discount_minor, 'applicable' => $this->productQuote($p, $lines) !== null, 'reason' => 'Produk atau minimum pembelian belum memenuhi syarat.'])->all();
    }

    public function stamp(array &$lines, array $result): void
    {
        $allocations = [];
        foreach ($result['applied_promotions'] ?? [$result['snapshot'] ?? []] as $quote) {
            foreach ($quote['allocations'] ?? [] as $a) {
                $allocations[$a['line_index']] = ($allocations[$a['line_index']] ?? 0) + $a['discount_minor'];
            }
        }
        $remaining = (int) $result['discount_minor'];
        if (! $allocations && $remaining > 0) {
            $terms = $result['snapshot']['terms'] ?? $result['snapshot'] ?? [];
            if (($terms['type'] ?? null) === 'free_product') {
                $matches = array_filter($lines, fn ($line) => $line['product_id'] == $terms['reward_product_id'] && ($line['variant_id'] ?? null) == ($terms['reward_variant_id'] ?? null));
                uasort($matches, fn ($a, $b) => $a['product_unit_minor'] <=> $b['product_unit_minor']);
                $index = array_key_first($matches);
                if ($index !== null) {
                    $allocations[$index] = $remaining;
                }
            } else {
                $ids = $terms['product_ids'] ?? [];
                if (is_string($ids)) {
                    $ids = json_decode($ids, true) ?? [];
                }
                $eligible = array_filter($lines, fn ($line) => ($terms['product_scope'] ?? 'all') !== 'selected' || in_array((int) $line['product_id'], $ids, true));
                $total = array_sum(array_column($eligible, 'total_minor'));
                $left = $remaining;
                foreach ($eligible as $index => $line) {
                    $amount = $index === array_key_last($eligible) ? $left : ($total ? $this->proportional((int) $line['total_minor'], $remaining, $total) : 0);
                    $allocations[$index] = $amount;
                    $left -= $amount;
                }
            }
        }
        foreach ($lines as $index => &$line) {
            $amount = min($remaining, $line['total_minor'], $allocations[$index] ?? 0);
            $line['discount_minor'] = $amount;
            $remaining -= $amount;
        }unset($line);
    }

    private function proportional(int $amount, int $discount, int $total): int
    {
        // Multiply/divide using quotient and remainder, avoiding overflow for large invoices.
        $q = 0;
        $r = 0;
        $baseQ = intdiv($amount, $total);
        $baseR = $amount % $total;
        while ($discount > 0) {
            if ($discount % 2 === 1) {
                $q += $baseQ;
                $r += $baseR;
                if ($r >= $total) {
                    $q++;
                    $r -= $total;
                }
            }
            $discount = intdiv($discount, 2);
            if ($discount > 0) {
                $baseQ *= 2;
                $baseR *= 2;
                if ($baseR >= $total) {
                    $baseQ++;
                    $baseR -= $total;
                }
            }
        }

        return $q;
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
