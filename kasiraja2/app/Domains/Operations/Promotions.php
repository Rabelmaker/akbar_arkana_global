<?php

namespace App\Domains\Operations;

use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Promotions
{
    public function __construct(private CashAccess $access) {}

    public function index(Request $request, int $merchant, string $kind): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = $this->query($merchant, $kind);
        if (! empty($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
        }

        return response()->json(['records' => $query->orderByDesc('id')->paginate(PageSize::get())->through(fn (object $row) => $this->view($row, $active->timezone)), 'timezone' => $active->timezone]);
    }

    public function store(Request $request, int $merchant, string $kind): JsonResponse
    {
        return $this->save($request, $merchant, $kind);
    }

    public function update(Request $request, int $merchant, string $kind, int $promotion): JsonResponse
    {
        return $this->save($request, $merchant, $kind, $promotion);
    }

    private function save(Request $request, int $merchant, string $kind, ?int $id = null): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($request, $merchant, $kind, $id): JsonResponse {
            $active = $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $existing = $id === null ? null : $this->query($merchant, $kind)->where('id', $id)->firstOrFail();
            $points = $kind === 'vouchers' && $request->input('issuance_mode', $existing->issuance_mode ?? 'public') === 'points';
            if ($points) {
                $request->merge(['code' => null]);
            }
            if ($kind === 'vouchers' && ! $points) {
                $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
            }
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'code' => $points ? ['nullable', 'prohibited'] : ($kind === 'vouchers' ? ['required', 'regex:/^[A-Z0-9][A-Z0-9_-]{2,49}$/D', Rule::unique('sales_promotions')->where('merchant_id', $merchant)->ignore($id)] : ['prohibited']),
                'type' => ['required', Rule::in($kind === 'vouchers' ? ['percentage', 'fixed', 'free_product'] : ['percentage', 'fixed'])], 'value' => ['required', CashAmounts::RULE],
                'min_purchase' => ['required', CashAmounts::RULE], 'max_discount' => ['nullable', CashAmounts::RULE],
                'max_uses' => ['nullable', 'integer', 'between:1,1000000000'],
                'start_date' => ['nullable', 'date_format:Y-m-d\TH:i'],
                'end_date' => ['nullable', 'date_format:Y-m-d\TH:i', Rule::when($request->filled('start_date'), 'after:start_date')],
                'issuance_mode' => ['sometimes', Rule::in($kind === 'vouchers' ? ['public', 'points'] : ['public'])],
                'point_cost' => [$points ? 'required' : 'nullable', 'integer', 'between:1,1000000000'],
                'valid_days' => ['nullable', 'integer', 'between:1,3650'],
                'reward_product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('tenant_id', $active->tenant_id)->whereNull('deleted_at')->where('is_active', true)],
                'reward_variant_id' => ['nullable', 'integer'],
                'gift_rules' => ['nullable', 'array'],
                'is_active' => ['required', 'boolean'],
                'product_scope' => ['sometimes', Rule::in(['all', 'selected'])],
                'product_ids' => ['sometimes', 'array', 'list', 'max:500'],
                'product_ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $active->tenant_id)->whereNull('deleted_at')],
            ]);
            $giftRules = null;
            if ($data['type'] === 'free_product' && ! empty($data['gift_rules'])) {
                $giftRules = app(VoucherGifts::class)->validate($data['gift_rules'], $active->tenant_id);
                abort_if($giftRules['mode'] === 'multiples' && CashAmounts::minor($data['min_purchase']) < 1, 422, 'Kelipatan hadiah memerlukan minimum pembelian.');
            }
            if ($data['type'] === 'free_product' && ! $giftRules) {
                abort_unless($points, 422, 'Atur pilihan produk gratis terlebih dahulu.');
                $product = DB::table('products')->where('tenant_id', $active->tenant_id)->where('id', $data['reward_product_id'] ?? 0)->whereNull('deleted_at')->where('is_active', true)->first();
                if (! $product) {
                    throw ValidationException::withMessages(['reward_product_id' => 'Pilih produk hadiah yang aktif.']);
                }
                if ($product->has_variants) {
                    if (! DB::table('product_variants')->where('product_id', $product->id)->where('id', $data['reward_variant_id'] ?? 0)->where('is_active', true)->exists()) {
                        throw ValidationException::withMessages(['reward_variant_id' => 'Pilih varian hadiah yang aktif.']);
                    }
                } elseif (! empty($data['reward_variant_id'])) {
                    throw ValidationException::withMessages(['reward_variant_id' => 'Produk ini tidak memiliki varian.']);
                }
                $data['product_scope'] = 'selected';
                $data['product_ids'] = [$product->id];
            }
            if (($data['product_scope'] ?? 'all') === 'selected' && empty($data['product_ids'])) {
                throw ValidationException::withMessages(['product_ids' => 'Pilih minimal satu produk.']);
            }

            $value = CashAmounts::minor($data['value']);
            if (($data['type'] !== 'free_product' && $value < 1) || ($data['type'] === 'percentage' && $value > 10000)) {
                throw ValidationException::withMessages(['value' => 'Nilai harus lebih dari nol; persentase maksimal 100%.']);
            }
            if (isset($data['max_uses']) && $data['max_uses'] < ($existing->used_count ?? 0)) {
                throw ValidationException::withMessages(['max_uses' => 'Kuota tidak boleh lebih kecil dari jumlah penggunaan.']);
            }
            $attributes = ['gift_rules' => $giftRules ? json_encode($giftRules, JSON_THROW_ON_ERROR) : null, 'rules_version' => $giftRules ? 4 : 3, 'issuance_mode' => $points ? 'points' : 'public', 'point_cost' => $points ? $data['point_cost'] : 0, 'valid_days' => array_key_exists('valid_days', $data) ? $data['valid_days'] : 30, 'reward_product_id' => $data['type'] === 'free_product' ? ($data['reward_product_id'] ?? null) : null, 'reward_variant_id' => $data['type'] === 'free_product' ? ($data['reward_variant_id'] ?? null) : null, 'product_scope' => $data['product_scope'] ?? 'all', 'product_ids' => ($data['product_scope'] ?? 'all') === 'selected' ? json_encode(array_map('intval', $data['product_ids']), JSON_THROW_ON_ERROR) : null, 'name' => $data['name'], 'code' => $kind === 'vouchers' && ! $points ? $data['code'] : null,
                'type' => $data['type'], 'value_units' => $value, 'min_purchase_minor' => CashAmounts::minor($data['min_purchase']),
                'max_discount_minor' => isset($data['max_discount']) ? CashAmounts::minor($data['max_discount']) : null,
                'max_uses' => $points ? null : ($data['max_uses'] ?? null), 'is_active' => $data['is_active'], 'updated_at' => now('UTC')];
            foreach (['start_date', 'end_date'] as $field) {
                $attributes[$field] = empty($data[$field]) ? null : CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data[$field], $active->timezone)->utc();
            }
            if ($id === null) {
                $id = DB::table('sales_promotions')->insertGetId(['merchant_id' => $merchant, 'kind' => $kind, ...$attributes, 'created_at' => now('UTC')]);
            } else {
                $this->query($merchant, $kind)->where('id', $id)->update($attributes);
            }

            return response()->json($this->view($this->query($merchant, $kind)->where('id', $id)->firstOrFail(), $active->timezone), $existing === null ? 201 : 200);
        }, attempts: 3);
    }

    public function archive(Request $request, int $merchant, string $kind, int $promotion): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate(['archived' => ['required', 'boolean']]);

        return DB::transaction(function () use ($request, $merchant, $kind, $promotion, $data): JsonResponse {
            $active = $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $query = $this->query($merchant, $kind)->where('id', $promotion);
            (clone $query)->firstOrFail();
            $query->update(['archived_at' => $data['archived'] ? now('UTC') : null, 'updated_at' => now('UTC')]);

            return response()->json($this->view($query->firstOrFail(), $active->timezone));
        }, attempts: 3);
    }

    public function destroy(Request $request, int $merchant, string $kind, int $promotion)
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($request, $merchant, $kind, $promotion) {
            $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $query = $this->query($merchant, $kind)->where('id', $promotion);
            (clone $query)->firstOrFail();
            $query->update(['deleted_at' => now(), 'is_active' => false, 'updated_at' => now()]);

            return response()->noContent();
        }, 3);
    }

    public function products(Request $request, int $merchant, string $kind): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        abort_unless(in_array($kind, ['discounts', 'vouchers'], true), 404);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'ids' => ['sometimes', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $query = DB::table('products')->where('tenant_id', $active->tenant_id)->whereNull('deleted_at');
        $selected = (clone $query)->whereIn('id', $data['ids'] ?? [])->get(['id', 'name', 'has_variants']);
        $found = $query->where('name', 'like', '%'.($data['q'] ?? '').'%')->orderBy('name')->limit(50)->get(['id', 'name', 'has_variants']);

        $products = $selected->merge($found)->unique('id')->values();
        $variants = DB::table('product_variants')->whereIn('product_id', $products->pluck('id'))->where('is_active', true)->get(['id', 'product_id', 'name'])->groupBy('product_id');

        $configuration = app(SaleCatalog::class)->configuration($active->tenant_id, $products->pluck('id')->all());

        return response()->json(['categories' => app(SaleCatalog::class)->categories($active->tenant_id), 'products' => $products->map(fn ($p) => [...(array) $p, 'groups' => $configuration['groups'][$p->id] ?? [], 'variants' => $variants->get($p->id, collect())->values()])]);
    }

    private function query(int $merchant, string $kind): Builder
    {
        abort_unless(in_array($kind, ['discounts', 'vouchers'], true), 404);

        return DB::table('sales_promotions')->where('merchant_id', $merchant)->where('kind', $kind)->whereNull('deleted_at');
    }

    private function view(object $row, string $timezone): array
    {
        return ['gift_rules' => json_decode($row->gift_rules ?? 'null', true), 'issuance_mode' => $row->issuance_mode, 'point_cost' => (int) $row->point_cost, 'valid_days' => $row->valid_days, 'reward_product_id' => $row->reward_product_id, 'reward_variant_id' => $row->reward_variant_id, 'product_scope' => $row->product_scope, 'product_ids' => json_decode($row->product_ids ?? '[]', true, flags: JSON_THROW_ON_ERROR), 'id' => $row->id, 'name' => $row->name, 'code' => $row->code, 'type' => $row->type,
            'value' => number_format($row->value_units / 100, 2, '.', ''), 'min_purchase' => number_format($row->min_purchase_minor / 100, 2, '.', ''),
            'max_discount' => $row->max_discount_minor === null ? null : number_format($row->max_discount_minor / 100, 2, '.', ''),
            'max_uses' => $row->max_uses, 'used_count' => (int) $row->used_count,
            'start_date' => $row->start_date ? CarbonImmutable::parse($row->start_date, 'UTC')->setTimezone($timezone)->format('Y-m-d\TH:i') : null,
            'end_date' => $row->end_date ? CarbonImmutable::parse($row->end_date, 'UTC')->setTimezone($timezone)->format('Y-m-d\TH:i') : null,
            'is_active' => (bool) $row->is_active, 'archived' => $row->archived_at !== null];
    }
}
