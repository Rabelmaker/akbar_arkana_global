<?php

namespace App\Domains\Catalog;

use App\Domains\Operations\InventoryMovements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductStock
{
    public function __construct(private CatalogAccess $access) {}

    public function show(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $record = $this->product($tenant, $product);
        $stocks = DB::table('product_stock_items as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('s.merchant_id', $merchant)->where('s.product_id', $product)->get(['s.variant_key', 'i.id', 'i.stock_units', 'i.minimum_stock_units'])->keyBy('variant_key');
        $variants = $record->has_variants ? DB::table('product_variants')->where('product_id', $product)->orderBy('id')->get(['id', 'name', 'sku', 'is_active']) : collect([(object) ['id' => 0, 'name' => $record->name, 'sku' => $record->sku, 'is_active' => $record->is_active]]);

        return response()->json(['items' => $variants->map(fn ($variant) => ['variant_id' => $variant->id ?: null, 'name' => $variant->name, 'sku' => $variant->sku,
            'is_active' => (bool) $variant->is_active, 'inventory_item_id' => $stocks->get($variant->id)?->id, 'minimum_stock' => (int) ($stocks->get($variant->id)?->minimum_stock_units ?? 0) / 10000, 'stock_units' => (int) ($stocks->get($variant->id)?->stock_units ?? 0)])->values()]);
    }

    public function adjust(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate(['variant_id' => ['nullable', 'integer', 'min:1'], 'quantity' => ['required', 'integer', 'between:1,9999999999']]);

        return DB::transaction(function () use ($request, $merchant, $product, $tenant, $data) {
            $this->access->lockTenant($request, $merchant, $tenant);
            $record = $this->product($tenant, $product);
            $key = (int) ($data['variant_id'] ?? 0);
            abort_unless((bool) $record->has_variants === ($key !== 0), 422, 'Pilih stok produk atau varian yang sesuai.');
            $this->sync($tenant, $merchant, $product);
            $item = DB::table('product_stock_items')->where(['merchant_id' => $merchant, 'product_id' => $product, 'variant_key' => $key])->value('inventory_item_id');
            abort_unless($item, 422, 'Varian bukan milik produk ini.');

            return app(InventoryMovements::class)->store($request, $merchant, $item);
        });
    }

    public function minimum(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate(['variant_id' => ['nullable', 'integer', 'min:1'], 'minimum_stock' => ['required', 'integer', 'between:0,9999999999']]);

        return DB::transaction(function () use ($request, $tenant, $merchant, $product, $data) {
            $this->access->lockTenant($request, $merchant, $tenant);
            $record = $this->product($tenant, $product);
            $key = (int) ($data['variant_id'] ?? 0);
            abort_unless((bool) $record->has_variants === ($key !== 0), 422, 'Pilih stok produk atau varian yang sesuai.');
            $this->sync($tenant, $merchant, $product);
            $item = DB::table('product_stock_items')->where(['merchant_id' => $merchant, 'product_id' => $product, 'variant_key' => $key])->value('inventory_item_id');
            abort_unless($item, 422, 'Varian bukan milik produk ini.');
            DB::table('inventory_items')->where('id', $item)->update(['minimum_stock_units' => $data['minimum_stock'] * 10000, 'updated_at' => now()]);

            return $this->show($request, $merchant, $product);
        });
    }

    public function guardChange(object $current, array $values): void
    {
        if (($current->type === 'recipe') === ($values['type'] === 'recipe') && (bool) $current->has_variants === (bool) $values['has_variants']) {
            return;
        }
        if (DB::table('product_stock_items as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->where('s.product_id', $current->id)->where(fn ($q) => $q->where('i.stock_units', '>', 0)->orWhereIn('i.id', DB::table('inventory_movements')->select('inventory_item_id')))->exists()) {
            throw ValidationException::withMessages(['type' => 'Jenis berbasis resep dan penggunaan varian terkunci setelah produk memiliki mutasi stok. Buat produk baru untuk konfigurasi stok berbeda.']);
        }
    }

    public function sync(int $tenant, int $merchant, int $product, int $user = 0, array $opening = [], bool $seedUnused = false, array $minimum = []): void
    {
        $record = DB::table('products')->where('tenant_id', $tenant)->where('id', $product)->firstOrFail();
        abort_unless(DB::table('merchants')->where('id', $merchant)->where('tenant_id', $tenant)->exists(), 404);
        if ($record->type === 'recipe' || $record->deleted_at !== null) {
            return;
        }
        $variants = $record->has_variants ? DB::table('product_variants')->where('product_id', $product)->get() : collect([(object) ['id' => 0, 'name' => $record->name]]);
        foreach ($variants as $variant) {
            $scope = ['merchant_id' => $merchant, 'product_id' => $product, 'variant_key' => $variant->id];
            $item = DB::table('product_stock_items')->where($scope)->value('inventory_item_id');
            $new = $item === null;
            if ($new) {
                $item = DB::table('inventory_items')->insertGetId(['merchant_id' => $merchant, 'name' => mb_substr($record->name.($variant->id ? ' · '.$variant->name : ''), 0, 150), 'minimum_stock_units' => (int) ($minimum[$variant->id] ?? 0) * 10000, 'kind' => 'products', 'unit' => 'pcs', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('product_stock_items')->insert([...$scope, 'inventory_item_id' => $item]);
            }
            $quantity = (int) ($opening[$variant->id] ?? 0);
            if ($user && $quantity > 0 && ($new || $seedUnused) && ! DB::table('inventory_movements')->where('inventory_item_id', $item)->exists()) {
                $units = $quantity * 10000;
                DB::table('inventory_items')->where('id', $item)->update(['stock_units' => $units]);
                DB::table('inventory_movements')->insert(['inventory_item_id' => $item, 'user_id' => $user, 'request_id' => substr(hash('sha256', 'product-opening:'.$item), 0, 32),
                    'delta_units' => $units, 'balance_units' => $units, 'unit' => 'pcs', 'note' => 'Stok awal produk', 'created_at' => now()]);
            }
        }
    }

    private function product(int $tenant, int $product): object
    {
        return DB::table('products')->where('tenant_id', $tenant)->where('id', $product)->whereNull('deleted_at')->whereIn('type', ['retail', 'service', 'bundle'])->firstOrFail();
    }
}
