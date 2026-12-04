<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VariantPhoto
{
    public function save(Request $r, int $merchant, int $product, int $variant)
    {
        $tenant = app(CatalogAccess::class)->tenant($r, $merchant);
        $r->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=3200,max_height=3200']]);

        return $this->change($r, $merchant, $tenant, $product, $variant, Str::uuid()->toString());
    }

    public function destroy(Request $r, int $merchant, int $product, int $variant)
    {
        $tenant = app(CatalogAccess::class)->tenant($r, $merchant);

        return $this->change($r, $merchant, $tenant, $product, $variant, null);
    }

    private function change(Request $r, int $merchant, int $tenant, int $product, int $variant, ?string $key)
    {
        DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product)->where('id', $variant)->firstOrFail();
        $files = app(ProductPhotoFiles::class);
        if ($key) {
            $files->store($r->file('photo'), $tenant, $product, $key);
        }
        try {
            $old = DB::transaction(function () use ($r, $merchant, $tenant, $product, $variant, $key) {
                app(CatalogAccess::class)->lockTenant($r, $merchant, $tenant);
                abort_unless(app(TenantEntitlements::class)->catalogWritable($tenant), 403);
                DB::table('products')->where('tenant_id', $tenant)->where('id', $product)->whereNull('deleted_at')->firstOrFail();
                $query = DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product)->where('id', $variant);
                $old = (clone $query)->lockForUpdate()->firstOrFail()->photo_key;
                $query->update(['photo_key' => $key, 'updated_at' => now()]);

                return $old;
            }, 3);
        } catch (\Throwable $e) {
            if ($key) {
                $files->remove($tenant, $product, $key);
            }throw $e;
        }
        if ($old) {
            $files->remove($tenant,$product,$old);
        }

return response()->json(['photo_url' => $key ? '/api/v1/product-gallery/'.$merchant.'/'.$product.'/media/'.$key.'/large' : null]);
    }
}
