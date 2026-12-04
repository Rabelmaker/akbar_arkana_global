<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantProducts
{
    public function __construct(private CatalogAccess $access, private TenantEntitlements $entitlements) {}

    public function update(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate([
            'selling_price' => ['present', 'nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'is_available' => ['required', 'boolean'],
        ]);

        return DB::transaction(function () use ($request, $merchant, $product, $tenant, $data): JsonResponse {
            $this->access->lockTenant($request, $merchant, $tenant);
            DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('id', $product)->firstOrFail(['id']);
            if (! $this->entitlements->catalogWritable($tenant)) {
                throw new HttpResponseException(response()->json(['code' => 'product_catalog_inactive'], 403));
            }

            $key = ['tenant_id' => $tenant, 'merchant_id' => $merchant, 'product_id' => $product];
            if ($data['selling_price'] === null && $data['is_available']) {
                DB::table('merchant_products')->where($key)->delete();
            } else {
                $now = now();
                DB::table('merchant_products')->upsert(
                    [[...$key, ...$data, 'created_at' => $now, 'updated_at' => $now]],
                    ['merchant_id', 'product_id'],
                    ['selling_price', 'is_available', 'updated_at'],
                );
            }

            return response()->json(null, 204);
        }, attempts: 3);
    }
}
