<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VoucherGifts
{
    public function validate(array $input, int $tenant): array
    {
        $data = Validator::make($input, [
            'scope' => ['required', Rule::in(['selected', 'categories', 'all'])],
            'category_ids' => ['sometimes', 'array', 'max:100'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists('product_categories', 'id')->where('tenant_id', $tenant)->whereNull('archived_at')],
            'minimum_price' => ['nullable', CashAmounts::RULE], 'maximum_price' => ['nullable', CashAmounts::RULE],
            'mode' => ['required', Rule::in(['fixed', 'multiples'])], 'quantity' => ['required', 'integer', 'between:1,100'], 'cap' => ['required', 'integer', 'between:1,100'],
            'candidates' => ['present', 'array', 'list', 'max:100'],
            'candidates.*' => ['array:product_id,variant_id,addon_ids,quantity'],
            'candidates.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')->where('is_active', true)],
            'candidates.*.variant_id' => ['nullable', 'integer'], 'candidates.*.quantity' => ['required', 'integer', 'between:1,100'],
            'candidates.*.addon_ids' => ['present', 'array', 'list', 'max:100'], 'candidates.*.addon_ids.*' => ['integer', 'distinct'],
        ])->validate();
        $data['category_ids'] = array_map('intval', $data['category_ids'] ?? []);
        $data['quantity'] = (int) $data['quantity'];
        $data['cap'] = (int) $data['cap'];
        $data['candidates'] = array_map(fn ($row) => [
            'product_id' => (int) $row['product_id'],
            'variant_id' => isset($row['variant_id']) ? (int) $row['variant_id'] : null,
            'addon_ids' => array_map('intval', $row['addon_ids']),
            'quantity' => (int) $row['quantity'],
        ], $data['candidates']);
        abort_if($data['scope'] === 'selected' && empty($data['candidates']), 422, 'Pilih minimal satu kandidat hadiah.');
        abort_if($data['scope'] === 'categories' && empty($data['category_ids']), 422, 'Pilih kategori hadiah.');
        $min = isset($data['minimum_price']) ? CashAmounts::minor($data['minimum_price']) : null;
        $max = isset($data['maximum_price']) ? CashAmounts::minor($data['maximum_price']) : null;
        abort_if($min !== null && $max !== null && $max < $min, 422, 'Batas harga hadiah tidak berurutan.');
        $configuration = app(SaleCatalog::class)->configuration($tenant, array_column($data['candidates'], 'product_id'));
        $seen = [];
        foreach ($data['candidates'] as $candidate) {
            $product = DB::table('products')->where('tenant_id', $tenant)->where('id', $candidate['product_id'])->firstOrFail();
            $variant = $candidate['variant_id'] ?? null;
            abort_if($product->has_variants && ! DB::table('product_variants')->where('product_id', $product->id)->where('id', $variant)->where('is_active', true)->exists(), 422, 'Pilih varian hadiah yang aktif.');
            abort_if(! $product->has_variants && $variant !== null, 422, 'Produk hadiah ini tidak memiliki varian.');
            $groups = $configuration['groups'][$product->id] ?? [];
            $valid = [];
            foreach ($groups as $group) {
                $choices = array_values(array_intersect(array_column($group['options'], 'id'), $candidate['addon_ids']));
                abort_if(count($choices) !== $group['min_selections'], 422, 'Tetapkan pilihan tambahan wajib untuk produk hadiah.');
                $valid = array_merge($valid, $choices);
            }
            abort_if(count($valid) !== count($candidate['addon_ids']), 422, 'Pilihan tambahan hadiah tidak tersedia.');
            $key = $product->id.':'.($variant ?? 0);
            abort_if(isset($seen[$key]), 422, 'Kandidat hadiah tidak boleh berulang.');
            $seen[$key] = true;
        }

        return $data;
    }

    /** Called under the tenant/store checkout lock; never trusts client gift lines. */
    public function apply(int $merchant, array &$sale, array $data, string $fulfillment): ?array
    {
        $promotion = null;
        $voucher = null;
        $terms = null;
        if (! empty($data['reward_voucher_id'])) {
            $checked = app(Loyalty::class)->checkoutTerms($merchant, $data);
            $voucher = $checked['voucher'];
            $terms = $checked['terms'];
        } elseif (trim($data['voucher_code'] ?? '') !== '') {
            $promotion = app(SalePromotions::class)->active($merchant)->where('kind', 'vouchers')->where('code', strtoupper(trim($data['voucher_code'])))->first();
            $terms = $promotion ? (array) $promotion : null;
        }
        if (! $terms || $terms['type'] !== 'free_product' || empty($terms['gift_rules'])) {
            return null;
        }
        $tenant = (int) DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        abort_unless(app(TenantEntitlements::class)->feature($tenant, 'promotions'), 403, 'Promosi memerlukan paket Growth atau Pro.');
        abort_if(! empty($data['discount_id']) || (! empty($data['reward_voucher_id']) && trim($data['voucher_code'] ?? '') !== '') || ($data['promotion_mode'] ?? '') === 'none', 422, 'Gunakan satu promosi per pesanan.');
        $rules = is_string($terms['gift_rules']) ? json_decode($terms['gift_rules'], true, flags: JSON_THROW_ON_ERROR) : $terms['gift_rules'];
        $ids = is_string($terms['product_ids'] ?? null) ? json_decode($terms['product_ids'], true) : ($terms['product_ids'] ?? []);
        $eligible = 0;
        foreach ($sale['lines'] as $line) {
            if (($terms['product_scope'] ?? 'all') === 'all' || in_array((int) $line['product_id'], $ids, true)) {
                $eligible += (int) $line['product_unit_minor'] * (int) $line['quantity'];
            }
        }
        $minimum = (int) $terms['min_purchase_minor'];
        abort_if($eligible <= 0 || $eligible < $minimum, 422, 'Minimum pembelian produk sasaran belum terpenuhi.');
        $wanted = min((int) $rules['cap'], (int) $rules['quantity'] * ($rules['mode'] === 'multiples' ? intdiv($eligible, max(1, $minimum)) : 1));
        $candidates = collect($rules['candidates'])->lazy();
        if ($rules['scope'] !== 'selected') {
            $categories = $rules['category_ids'] ?? [];
            if ($rules['scope'] === 'categories') {
                $categories = array_merge($categories, DB::table('product_categories')->where('tenant_id', $tenant)->whereIn('parent_id', $categories)->pluck('id')->all());
            }
            $query = app(SaleCatalog::class)->available($tenant, $merchant);
            if ($rules['scope'] === 'categories') {
                $query->whereIn('products.category_id', $categories);
            }
            $configured = array_column($rules['candidates'], 'product_id');
            // Products requiring variant/add-on choices must be explicitly configured above.
            $fallback = $query->where('products.has_variants', false)->whereNotIn('products.id', $configured)->orderBy('products.id')->cursor()->map(fn ($p) => ['product_id' => $p->id, 'variant_id' => null, 'addon_ids' => [], 'quantity' => $wanted]);
            $candidates = $candidates->concat($fallback);
        }
        $remaining = $wanted;
        $allocations = [];
        $giftLines = [];
        $discount = 0;
        $stock = $sale['stock'];
        foreach ($candidates as $candidate) {
            if (! $remaining) {
                break;
            }
            $product = DB::table('products')->where('tenant_id', $tenant)->where('id', $candidate['product_id'])->first();
            if (! $product) {
                continue;
            }
            if ($rules['scope'] === 'categories' && ! in_array($product->category_id, $categories, true)) {
                continue;
            }
            $available = app(SaleCatalog::class)->available($tenant, $merchant)->where('products.id', $product->id)->first();
            if (! $available) {
                continue;
            }
            $configuration = app(SaleCatalog::class)->configuration($tenant, [$product->id]);
            $card = app(SaleCatalog::class)->card($available, $merchant, $configuration);
            $normal = empty($candidate['variant_id']) ? $card['price_minor'] : (collect($card['variants'])->firstWhere('id', $candidate['variant_id'])['price_minor'] ?? null);
            if ($normal === null) {
                continue;
            }
            if (isset($rules['minimum_price']) && $normal < CashAmounts::minor($rules['minimum_price'])) {
                continue;
            }
            if (isset($rules['maximum_price']) && $normal > CashAmounts::minor($rules['maximum_price'])) {
                continue;
            }
            $quantity = min($remaining, (int) $candidate['quantity']);
            try {
                $one = app(SalePricing::class)->prepare($tenant, $merchant, [[...$candidate, 'quantity' => 1]], fulfillment: $fulfillment);
            } catch (ValidationException) {
                continue;
            } catch (HttpException $e) {
                if ($e->getStatusCode() !== 422) {
                    throw $e;
                }

                continue;
            }
            foreach ($one['stock'] as $item => $units) {
                if (! $units) {
                    continue;
                }
                $record = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $item)->lockForUpdate()->first();
                $available = $record && ! $record->archived_at ? max(0, (int) $record->stock_units - app(StockReservations::class)->held((int) $item) - ($stock[$item] ?? 0)) : 0;
                $quantity = min($quantity, intdiv($available, $units));
            }
            if ($quantity < 1) {
                continue;
            }
            $gift = $one['lines'][0];
            $gift['quantity'] = $quantity;
            $gift['total_minor'] = $gift['unit_minor'] * $quantity;
            $gift['is_gift'] = true;
            $gift['gift_promotion_id'] = $terms['id'];
            if ($gift['unit_cost_minor'] === null) {
                continue;
            }
            $index = count($sale['lines']) + count($giftLines);
            $allocations[] = ['line_index' => $index, 'discount_minor' => $gift['total_minor']];
            $discount += $gift['total_minor'];
            $giftLines[] = $gift;
            foreach ($one['stock'] as $item => $units) {
                $stock[$item] = ($stock[$item] ?? 0) + $units * $quantity;
            }
            $remaining -= $quantity;
        }
        abort_if($remaining > 0, 422, 'Stok atau konfigurasi produk gratis tidak mencukupi. Voucher tidak diterapkan.');
        $sale['lines'] = [...$sale['lines'], ...$giftLines];
        $sale['stock'] = $stock;
        $sale['total'] += $discount;
        abort_if($sale['total'] > CashAmounts::MAX_MINOR, 422, 'Total pesanan melebihi batas nominal.');
        // Only customer-visible terms and gifts require another review. Usage counters and
        // current inventory cost may change independently before consumption.
        $reviewTerms = array_intersect_key($terms, array_flip(['id', 'name', 'type', 'min_purchase_minor', 'product_scope', 'product_ids']));
        $reviewLines = array_map(fn ($line) => array_diff_key($line, array_flip(['unit_cost_minor', 'cost_snapshot', 'discount_minor'])), $giftLines);
        $sale['gift_signature'] = hash('sha256', json_encode([$reviewTerms, $rules, $reviewLines], JSON_THROW_ON_ERROR));
        $quote = ['promotion_id' => $promotion?->id, 'name' => $terms['name'], 'code' => $voucher?->code ?? $terms['code'], 'type' => 'free_product', 'discount_minor' => $discount, 'allocations' => $allocations, 'gift_rules' => $rules, 'eligible_subtotal_minor' => $eligible];
        if ($voucher) {
            $quote = [...$quote, 'reward_voucher_id' => $voucher->id, 'terms' => $terms];
        }
        $result = ['id' => $promotion?->id, 'discount_minor' => $discount, 'total_minor' => $sale['total'] - $discount, 'snapshot' => $quote, 'applied_promotions' => [$quote]];
        app(SalePromotions::class)->stamp($sale['lines'], $result);

        return $result;
    }
}
