<?php

namespace App\Domains\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductAttributes
{
    public function __construct(private CatalogIdentifiers $identifiers) {}

    public function prepare(int $tenant, array $data, ?object $current = null): array
    {
        $category = $this->category($tenant, $data, $current);
        $barcode = $data['barcode'] ?? null;
        $this->identifiers->validate($tenant, $data['sku'], $barcode, product: $current?->id);

        $values = [
            'custom_tags' => array_key_exists('custom_tags', $data) ? json_encode(collect($data['custom_tags'])->map(fn ($tag) => trim($tag))->filter()->unique(fn ($tag) => mb_strtolower($tag))->values()->all()) : ($current->custom_tags ?? null),
            'name' => $data['name'], 'sku' => $data['sku'], 'barcode' => $barcode,
            'description' => $data['description'] ?? null, 'category_id' => $category,
            'selling_price' => $data['selling_price'], 'cost_price' => $data['cost_price'] ?? null,
            'has_variants' => $data['has_variants'] ?? (bool) ($current->has_variants ?? false),
            'type' => $data['type'], 'is_active' => $data['is_active'],
            'is_featured' => $data['is_featured'] ?? ($current->is_featured ?? false), 'is_specialty' => $data['is_specialty'] ?? ($current->is_specialty ?? false),
        ];
        if ($current) {
            app(ProductStock::class)->guardChange($current, $values);
        }

        return $values;
    }

    private function category(int $tenant, array $data, ?object $current): int
    {
        $scope = DB::table('product_categories')->where('tenant_id', $tenant);
        $root = (clone $scope)->where('id', $data['category_id'])->whereNull('parent_id')->first();
        if ($root === null) {
            throw ValidationException::withMessages(['category_id' => __('Pilih kategori utama dari tenant ini.')]);
        }

        $subcategory = $data['subcategory_id'] ?? null;
        $leaf = $subcategory === null ? $root : (clone $scope)->where('id', $subcategory)->where('parent_id', $root->id)->first();
        if ($leaf === null) {
            throw ValidationException::withMessages(['subcategory_id' => __('Subkategori tidak berada di bawah kategori yang dipilih.')]);
        }
        if (($root->archived_at !== null || $leaf->archived_at !== null) && (int) ($current?->category_id ?? 0) !== (int) $leaf->id) {
            throw ValidationException::withMessages(['category_id' => __('Pilih klasifikasi yang masih aktif.')]);
        }

        return $leaf->id;
    }
}
