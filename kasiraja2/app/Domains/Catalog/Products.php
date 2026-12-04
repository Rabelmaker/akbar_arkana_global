<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Products
{
    public function __construct(
        private CatalogAccess $access,
        private ProductAttributes $attributes,
        private TenantEntitlements $entitlements,
        private CatalogProducts $catalog,
    ) {}

    public function index(Request $request, int $merchant): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'has_variants' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = $this->catalog->query($tenant, $merchant);
        if (isset($data['q']) && $data['q'] !== '') {
            $term = '%'.$data['q'].'%';
            $query->where(fn (Builder $query) => $query->where('products.name', 'like', $term)
                ->orWhere('products.sku', 'like', $term)->orWhere('products.barcode', 'like', $term));
        }
        if (isset($data['category_id'])) {
            $id = $data['category_id'];
            $query->where(fn (Builder $query) => $query->where('classification.id', $id)->orWhere('classification.parent_id', $id));
        }

        if (isset($data['has_variants'])) {
            $query->where('products.has_variants', (bool) $data['has_variants']);
        }
        $page = $query->orderBy('products.name')->orderBy('products.id')->paginate(PageSize::get());
        $page->through(fn (object $product) => $this->catalog->resource($product, $merchant));

        return response()->json([
            'products' => $page->items(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'quota' => $this->entitlements->productQuota($tenant),
        ]);
    }

    public function show(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);

        return response()->json([...$this->record($tenant, $merchant, $product), 'configuration' => app(ProductConfiguration::class)->read($tenant, $merchant, $product)]);
    }

    public function store(ProductRequest $request, int $merchant): JsonResponse
    {
        return $this->save($request, $merchant);
    }

    public function update(ProductRequest $request, int $merchant, int $product): JsonResponse
    {
        return $this->save($request, $merchant, $product);
    }

    public function destroy(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);

        return DB::transaction(function () use ($request, $tenant, $merchant, $product) {
            $this->access->lockTenant($request, $merchant, $tenant);
            abort_unless($this->entitlements->catalogWritable($tenant), 403);
            $record = DB::table('products')->where('tenant_id', $tenant)->where('id', $product)->firstOrFail();
            if ($record->deleted_at === null) {
                DB::table('products')->where('id', $product)->update(['deleted_at' => now(), 'updated_at' => now()]);
            }

            return response()->noContent();
        }, 3);
    }

    private function save(ProductRequest $request, int $merchant, ?int $id = null): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validated();

        return DB::transaction(function () use ($request, $merchant, $tenant, $data, $id): JsonResponse {
            $this->access->lockTenant($request, $merchant, $tenant);
            $scope = DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant);
            $current = $id === null ? null : (clone $scope)->where('id', $id)->firstOrFail();
            $quota = $this->entitlements->productQuota($tenant);
            if (! $quota['enabled']) {
                throw new HttpResponseException(response()->json(['code' => 'product_catalog_inactive'], 403));
            }
            if ($id === null && $quota['used'] >= $quota['limit']) {
                throw new HttpResponseException(response()->json(['code' => 'tenant_product_quota_reached'], 409));
            }

            if (! array_key_exists('has_variants', $data) && ! empty($data['configuration']['variants'])) {
                $data['has_variants'] = true;
            }
            $values = [...$this->attributes->prepare($tenant, $data, $current), 'updated_at' => now()];

            if ($id === null) {
                $id = DB::table('products')->insertGetId([...$values, 'tenant_id' => $tenant, 'created_at' => now()]);
            } else {
                (clone $scope)->where('id', $id)->update($values);
            }

            if (isset($data['configuration'])) {
                if (! $values['has_variants']) {
                    unset($data['configuration']['variants']);
                }
                app(ProductConfiguration::class)->save($tenant, $merchant, $id, $data['configuration']);
                // The complete editor has one price and availability control for this branch.
                DB::table('merchant_products')->where('tenant_id', $tenant)->where('merchant_id', $merchant)->where('product_id', $id)->delete();
            }

            if ($values['has_variants'] && ! DB::table('product_variants')->where('product_id', $id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['has_variants' => 'Tambahkan minimal satu varian aktif sebelum menggunakan varian.']);
            }

            $minimum = [0 => (int) ($data['minimum_stock'] ?? 0)];
            $opening = [0 => (int) ($data['opening_stock'] ?? 0)];
            $variantIds = DB::table('product_variants')->where('product_id', $id)->pluck('id', 'sku');
            foreach ($data['configuration']['variants'] ?? [] as $variant) {
                if (isset($variantIds[$variant['sku']])) {
                    $opening[$variantIds[$variant['sku']]] = (int) ($variant['opening_stock'] ?? 0);
                    $minimum[$variantIds[$variant['sku']]] = (int) ($variant['minimum_stock'] ?? 0);
                }
            }
            app(ProductStock::class)->sync($tenant, $merchant, $id, $request->user()->id, $opening, false, $minimum);

            return response()->json([...$this->record($tenant, $merchant, $id), 'configuration' => app(ProductConfiguration::class)->read($tenant, $merchant, $id)], $current === null ? 201 : 200);
        }, attempts: 3);
    }

    private function record(int $tenant, int $merchant, int $product): array
    {
        return $this->catalog->resource($this->catalog->query($tenant, $merchant)->where('products.id', $product)->firstOrFail(), $merchant);
    }
}
