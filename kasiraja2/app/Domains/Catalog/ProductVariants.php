<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductVariants
{
    public function __construct(
        private CatalogAccess $access,
        private CatalogIdentifiers $identifiers,
        private TenantEntitlements $entitlements,
    ) {}

    public function index(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $parent = $this->product($tenant, $merchant, $product);

        return response()->json([
            'variants' => $this->variants($tenant, $product)->orderBy('name')->orderBy('id')->get()
                ->map(fn (object $variant) => $this->resource($parent, $variant)),
        ]);
    }

    public function store(ProductVariantRequest $request, int $merchant, int $product): JsonResponse
    {
        return $this->save($request, $merchant, $product);
    }

    public function update(ProductVariantRequest $request, int $merchant, int $product, int $variant): JsonResponse
    {
        return $this->save($request, $merchant, $product, $variant);
    }

    private function save(ProductVariantRequest $request, int $merchant, int $product, ?int $id = null): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validated();

        return DB::transaction(function () use ($request, $merchant, $tenant, $product, $data, $id): JsonResponse {
            $this->access->lockTenant($request, $merchant, $tenant);

            $record = $this->persist($tenant, $merchant, $product, $data, $id);
            if ($id === null && $data['is_active'] && $this->variants($tenant, $product)->count() === 1) {
                $parentRecord = DB::table('products')->where('id', $product)->firstOrFail();
                app(ProductStock::class)->guardChange($parentRecord, ['type' => $parentRecord->type, 'has_variants' => true]);
                DB::table('products')->where('id', $product)->update(['has_variants' => true, 'updated_at' => now()]);
            }

            if (DB::table('products')->where('id', $product)->value('has_variants') && ! $this->variants($tenant, $product)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Pertahankan minimal satu varian aktif atau matikan Gunakan varian pada produk.']);
            }

            app(ProductStock::class)->sync($tenant, $merchant, $product, $request->user()->id, [$record['id'] => (int) ($data['opening_stock'] ?? 0)], false, [$record['id'] => (int) ($data['minimum_stock'] ?? 0)]);

            return response()->json($record, $id === null ? 201 : 200);
        }, attempts: 3);
    }

    public function persist(int $tenant, int $merchant, int $product, array $data, ?int $id = null): array
    {
        $parent = $this->product($tenant, $merchant, $product);
        $scope = $this->variants($tenant, $product);
        $current = $id === null ? null : (clone $scope)->where('id', $id)->firstOrFail();
        if (! $this->entitlements->catalogWritable($tenant)) {
            throw new HttpResponseException(response()->json(['code' => 'product_catalog_inactive'], 403));
        }

        $nameKey = Str::lower($data['name']);
        $duplicate = (clone $scope)->where('name_key', $nameKey)
            ->when($id !== null, fn (Builder $q) => $q->where('id', '!=', $id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => __('Nama varian sudah digunakan pada produk ini.')]);
        }

        $barcode = $data['barcode'] ?? null;
        $this->identifiers->validate($tenant, $data['sku'], $barcode, variant: $id);
        $custom = $data['custom_configuration'] ?? (isset($data['selling_price']) || isset($data['cost_price']) || (bool) ($current->custom_configuration ?? false));
        $values = [
            'name' => $data['name'], 'name_key' => $nameKey, 'sku' => $data['sku'], 'barcode' => $barcode,
            'custom_configuration' => $custom,
            'selling_price' => $custom ? ($data['selling_price'] ?? null) : ($current->selling_price ?? null), 'cost_price' => $custom ? ($data['cost_price'] ?? null) : ($current->cost_price ?? null),
            'is_active' => $data['is_active'], 'updated_at' => now(),
        ];

        if ($id === null) {
            $id = DB::table('product_variants')->insertGetId([
                ...$values, 'tenant_id' => $tenant, 'product_id' => $product, 'created_at' => now(),
            ]);
        } else {
            (clone $scope)->where('id', $id)->update($values);
        }

        return $this->resource($parent, $scope->where('id', $id)->firstOrFail());
    }

    private function product(int $tenant, int $merchant, int $product): object
    {
        return DB::table('products')
            ->leftJoin('merchant_products as branch', fn ($join) => $join->on('branch.product_id', '=', 'products.id')
                ->on('branch.tenant_id', '=', 'products.tenant_id')->where('branch.merchant_id', $merchant))
            ->join('product_categories as category', 'category.id', '=', 'products.category_id')
            ->leftJoin('product_categories as parent', 'parent.id', '=', 'category.parent_id')
            ->whereNull('products.deleted_at')->where('products.tenant_id', $tenant)->where('products.id', $product)
            ->firstOrFail(['products.selling_price', 'products.cost_price', 'products.is_active',
                'branch.selling_price as branch_price', 'branch.is_available as branch_available',
                'category.archived_at as category_archived_at', 'parent.archived_at as parent_archived_at']);
    }

    private function variants(int $tenant, int $product): Builder
    {
        return DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product);
    }

    private function resource(object $parent, object $variant): array
    {
        return [
            'photo_url' => $variant->photo_key ? '/api/v1/product-gallery/'.request()->route('merchant').'/'.$variant->product_id.'/media/'.$variant->photo_key.'/large' : null, 'custom_configuration' => (bool) $variant->custom_configuration, 'id' => $variant->id, 'name' => $variant->name, 'sku' => $variant->sku, 'barcode' => $variant->barcode,
            'selling_price' => $this->money($variant->selling_price),
            'cost_price' => $this->money($variant->cost_price),
            'effective_selling_price' => $this->money(($variant->custom_configuration ? $variant->selling_price : null) ?? $parent->branch_price ?? $parent->selling_price),
            'effective_cost_price' => $this->money(($variant->custom_configuration ? $variant->cost_price : null) ?? $parent->cost_price),
            'is_active' => (bool) $variant->is_active,
            'effective_active' => (bool) $variant->is_active && (bool) $parent->is_active
                && (bool) ($parent->branch_available ?? true) && $parent->category_archived_at === null && $parent->parent_archived_at === null,
        ];
    }

    private function money(int|float|string|null $price): ?string
    {
        return $price === null ? null : number_format((float) $price, 2, '.', '');
    }
}
