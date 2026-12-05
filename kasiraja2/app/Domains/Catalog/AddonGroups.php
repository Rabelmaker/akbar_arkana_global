<?php

namespace App\Domains\Catalog;

use App\Domains\Operations\InventoryValuation;
use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddonGroups
{
    public function __construct(private CatalogAccess $access, private TenantEntitlements $entitlements) {}

    public function index(Request $request, int $merchant): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $groups = $this->groups($tenant)->orderBy('name')->orderBy('id')->get();
        $options = DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->orderBy('id')->get()->groupBy('group_id');

        $components = $this->components($merchant, $options->flatten(1)->pluck('id')->all());

        return response()->json([
            'groups' => $groups->map(fn (object $group) => $this->resource($group, $options->get($group->id, collect()), $components)),
        ]);
    }

    public function store(AddonGroupRequest $request, int $merchant): JsonResponse
    {
        return $this->save($request, $merchant);
    }

    public function update(AddonGroupRequest $request, int $merchant, int $group): JsonResponse
    {
        return $this->save($request, $merchant, $group);
    }

    public function assigned(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $this->verifyProduct($tenant, $product);

        return response()->json([
            'group_ids' => $this->assignments($tenant, $product)->orderBy('group_id')->pluck('group_id'),
        ]);
    }

    public function assign(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate([
            'group_ids' => ['present', 'array', 'list', 'max:50'],
            'group_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $ids = array_map('intval', $data['group_ids']);

        DB::transaction(function () use ($request, $merchant, $tenant, $product, $ids): void {
            $this->lockWritable($request, $merchant, $tenant);
            $this->verifyProduct($tenant, $product);
            $scope = $this->assignments($tenant, $product);
            $previous = $scope->pluck('group_id')->map(fn ($id) => (int) $id)->all();
            $groups = $this->groups($tenant)->whereIn('id', $ids)->get(['id', 'is_active']);
            if ($groups->count() !== count($ids) || $groups->contains(
                fn (object $group) => ! $group->is_active && ! in_array((int) $group->id, $previous, true),
            )) {
                throw ValidationException::withMessages(['group_ids' => __('Pilih grup add-on aktif dari tenant ini.')]);
            }

            $scope->whereNotIn('group_id', $ids)->delete();
            foreach (array_diff($ids, $previous) as $id) {
                DB::table('product_addon_groups')->insert(['tenant_id' => $tenant, 'product_id' => $product, 'group_id' => $id]);
            }
        }, attempts: 3);

        return response()->json(['group_ids' => $ids]);
    }

    public function destroy(Request $request, int $merchant, int $group, ?int $option = null)
    {
        $tenant = $this->access->tenant($request, $merchant);

        return DB::transaction(function () use ($request, $merchant, $tenant, $group, $option) {
            $this->lockWritable($request, $merchant, $tenant);
            $parent = $this->groups($tenant)->where('id', $group)->firstOrFail();
            if ($option === null) {
                DB::table('addon_groups')->where('id', $group)->update(['deleted_at' => now(), 'name_key' => (string) Str::uuid(), 'updated_at' => now()]);
            } else {
                $scope = DB::table('addon_options')->where('tenant_id', $tenant)->where('group_id', $group)->whereNull('deleted_at');
                (clone $scope)->where('id', $option)->firstOrFail();
                $remaining = (clone $scope)->where('id', '!=', $option)->where('is_active', true)->count();
                abort_if($parent->min_selections > $remaining, 409, 'Ubah minimum pilihan grup terlebih dahulu sebelum menghapus opsi ini.');
                DB::table('addon_options')->where('id', $option)->update(['deleted_at' => now(), 'name_key' => (string) Str::uuid(), 'updated_at' => now()]);
                $this->groups($tenant)->where('id', $group)->update(['max_selections' => min($parent->max_selections, $remaining), 'updated_at' => now()]);
            }

            return response()->noContent();
        }, 3);
    }

    private function save(AddonGroupRequest $request, int $merchant, ?int $id = null): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validated();

        try {
            return DB::transaction(function () use ($request, $merchant, $tenant, $id, $data): JsonResponse {
                $this->lockWritable($request, $merchant, $tenant);
                $groups = $this->groups($tenant);
                $group = $id === null ? null : (clone $groups)->where('id', $id)->firstOrFail();
                $options = DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('group_id', $id);
                $existing = $group === null ? collect() : $options->get(['id', 'name_key'])->keyBy('id');
                $optionIds = collect($data['options'])->pluck('id')->filter()->map(fn ($value) => (int) $value);
                if ($optionIds->count() !== $existing->count() || $optionIds->diff($existing->keys())->isNotEmpty()) {
                    throw ValidationException::withMessages(['options' => __('Pertahankan opsi yang sudah ada dan nonaktifkan opsi yang tidak dipakai.')]);
                }
                $optionNames = collect($data['options'])->map(fn (array $option) => Str::lower($option['name']));
                if ($optionNames->duplicates()->isNotEmpty()) {
                    throw ValidationException::withMessages(['options' => __('Nama opsi dalam satu grup harus unik.')]);
                }
                $activeOptions = collect($data['options'])->where('is_active', true)->count();
                if ($data['is_active'] && $data['max_selections'] > $activeOptions) {
                    throw ValidationException::withMessages(['max_selections' => __('Jumlah pilihan maksimum melebihi opsi aktif.')]);
                }
                $now = now();
                $values = [
                    'name' => $data['name'], 'name_key' => Str::lower($data['name']),
                    'min_selections' => $data['min_selections'], 'max_selections' => $data['max_selections'],
                    'is_active' => $data['is_active'], 'updated_at' => $now,
                ];
                if ($group === null) {
                    $id = DB::table('addon_groups')->insertGetId([...$values, 'tenant_id' => $tenant, 'created_at' => $now]);
                } else {
                    (clone $groups)->where('id', $id)->update($values);
                }

                $this->saveOptions($tenant, $merchant, $id, $data['options'], $existing->all());

                return response()->json($this->resource(
                    $groups->where('id', $id)->firstOrFail(),
                    DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('group_id', $id)->orderBy('id')->get(),
                    $this->components($merchant, DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('group_id', $id)->pluck('id')->all()),
                ), $group === null ? 201 : 200);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('Nama grup atau opsi sudah digunakan.')]);
        }
    }

    private function saveOptions(int $tenant, int $merchant, int $group, array $options, array $existing): void
    {
        $now = now();
        $scope = DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('group_id', $group);
        // Free renamed keys first so two existing options can exchange names atomically.
        foreach ($options as $option) {
            $id = $option['id'] ?? null;
            if ($id !== null && $existing[$id]->name_key !== Str::lower($option['name'])) {
                (clone $scope)->where('id', $id)->update(['name_key' => (string) Str::uuid()]);
            }
        }
        foreach ($options as $option) {
            $values = [
                'name' => $option['name'], 'name_key' => Str::lower($option['name']),
                ...(isset($option['unit']) ? ['unit' => $option['unit']] : []),
                'price_delta' => $option['price_delta'], 'is_active' => $option['is_active'], 'updated_at' => $now,
            ];
            if (isset($option['id'])) {
                (clone $scope)->where('id', $option['id'])->update($values);
            } else {
                $option['id'] = DB::table('addon_options')->insertGetId([
                    ...$values, 'tenant_id' => $tenant, 'group_id' => $group, 'created_at' => $now,
                ]);
            }
            if (array_key_exists('components', $option)) {
                $ids = array_column($option['components'], 'inventory_item_id');
                $items = DB::table('inventory_items')->where('merchant_id', $merchant)->whereIn('kind', ['ingredients', 'packaging'])->whereIn('id', $ids)->whereNull('archived_at')->count();
                if ($items !== count($ids) || count(array_unique($ids)) !== count($ids)) {
                    throw ValidationException::withMessages(['options' => 'Pilih bahan baku atau alat dan kemasan aktif dari toko ini, tanpa duplikat.']);
                }
                DB::table('addon_components')->where('merchant_id', $merchant)->where('addon_option_id', $option['id'])->delete();
                foreach ($option['components'] as $component) {
                    $item = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $component['inventory_item_id'])->firstOrFail();
                    $input = (string) $component['quantity'];
                    $unit = $component['input_unit'] ?? $item->unit;
                    $v = app(InventoryValuation::class);
                    $component = ['inventory_item_id' => $item->id, 'quantity' => $v->quantity($item, $input, $unit), 'input_quantity' => $input, 'input_unit' => $unit, 'conversion_factor' => $v->factor($item, $unit)];
                    DB::table('addon_components')->insert([...$component, 'merchant_id' => $merchant, 'addon_option_id' => $option['id']]);
                }
            }
        }
    }

    private function components(int $merchant, array $options)
    {
        return DB::table('addon_components as c')->join('inventory_items as i', 'i.id', '=', 'c.inventory_item_id')->where('c.merchant_id', $merchant)->whereIn('c.addon_option_id', $options)
            ->get(['c.addon_option_id', 'c.inventory_item_id', 'c.quantity', 'i.name', 'i.unit', 'i.kind'])->groupBy('addon_option_id');
    }

    private function resource(object $group, iterable $options, $components): array
    {
        return [
            'id' => $group->id, 'name' => $group->name,
            'min_selections' => $group->min_selections, 'max_selections' => $group->max_selections,
            'is_active' => (bool) $group->is_active,
            'options' => collect($options)->map(fn (object $option) => [
                'id' => $option->id, 'name' => $option->name, 'unit' => $option->unit,
                'components' => $components->get($option->id, collect())->map(fn ($row) => ['inventory_item_id' => $row->inventory_item_id, 'quantity' => $row->quantity, 'name' => $row->name, 'unit' => $row->unit, 'kind' => $row->kind])->values(),
                'price_delta' => number_format((float) $option->price_delta, 2, '.', ''),
                'is_active' => (bool) $option->is_active,
            ])->values(),
        ];
    }

    private function lockWritable(Request $request, int $merchant, int $tenant): void
    {
        $this->access->lockTenant($request, $merchant, $tenant);
        if (! $this->entitlements->catalogWritable($tenant)) {
            throw new HttpResponseException(response()->json(['code' => 'product_catalog_inactive'], 403));
        }
    }

    private function groups(int $tenant): Builder
    {
        return DB::table('addon_groups')->whereNull('deleted_at')->where('tenant_id', $tenant);
    }

    private function assignments(int $tenant, int $product): Builder
    {
        return DB::table('product_addon_groups')->where('tenant_id', $tenant)->where('product_id', $product)->whereIn('group_id', DB::table('addon_groups')->select('id')->whereNull('deleted_at'));
    }

    private function verifyProduct(int $tenant, int $product): void
    {
        DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('id', $product)->firstOrFail(['id']);
    }
}
