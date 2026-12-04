<?php

namespace App\Domains\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogIdentifiers
{
    public function validate(int $tenant, string $sku, ?string $barcode, ?int $product = null, ?int $variant = null): void
    {
        $products = DB::table('products')->where('tenant_id', $tenant)
            ->when($product !== null, fn (Builder $q) => $q->where('id', '!=', $product));
        $variants = DB::table('product_variants')->where('tenant_id', $tenant)
            ->when($variant !== null, fn (Builder $q) => $q->where('id', '!=', $variant));

        if ((clone $products)->where('sku', $sku)->exists() || (clone $variants)->where('sku', $sku)->exists()) {
            throw ValidationException::withMessages(['sku' => __('SKU sudah digunakan di tenant ini.')]);
        }

        if ($barcode !== null && ($products->where('barcode', $barcode)->exists() || $variants->where('barcode', $barcode)->exists())) {
            throw ValidationException::withMessages(['barcode' => __('Kode batang sudah digunakan di tenant ini.')]);
        }
    }
}
