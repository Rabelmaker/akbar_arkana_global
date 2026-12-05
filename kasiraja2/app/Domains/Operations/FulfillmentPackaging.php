<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FulfillmentPackaging
{
    public function rows(int $merchant, int $product, int $variant = 0): array
    {
        return DB::table('fulfillment_packaging')->where('merchant_id', $merchant)->where('product_id', $product)->where('variant_key', $variant)->orderBy('fulfillment')->get()->map(fn ($r) => ['fulfillment' => $r->fulfillment, 'inventory_item_id' => $r->inventory_item_id, 'quantity' => $r->quantity, 'price_included' => (bool) $r->price_included, 'use_master_price' => true])->all();
    }

    public function save(int $merchant, int $product, int $variant, array $rows): void
    {
        if (! collect($rows)->contains(fn ($r) => isset($r['fulfillment']))) {
            return;
        }
        if (count($rows) !== 2 || collect($rows)->pluck('fulfillment')->sort()->values()->all() !== ['dine_in', 'takeaway']) {
            throw ValidationException::withMessages(['packaging' => 'Atur masing-masing satu kemasan Dine-in dan Takeaway, atau pilih Tanpa kemasan.']);
        }
        foreach ($rows as $row) {
            if ($row['inventory_item_id'] !== null) {
                abort_unless(DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $row['inventory_item_id'])->where('kind', 'packaging')->whereNull('archived_at')->exists(), 422, 'Kemasan tidak tersedia di toko ini.');
            }
        }
        DB::table('fulfillment_packaging')->where('merchant_id', $merchant)->where('product_id', $product)->where('variant_key', $variant)->delete();
        foreach ($rows as $row) {
            DB::table('fulfillment_packaging')->insert(['merchant_id' => $merchant, 'product_id' => $product, 'variant_key' => $variant, 'fulfillment' => $row['fulfillment'], 'inventory_item_id' => $row['inventory_item_id'], 'quantity' => $row['quantity'], 'price_included' => $row['price_included'] ?? true]);
        }
    }

    public function option(int $merchant, int $product, ?int $variant, string $mode): ?array
    {
        $key = $variant && DB::table('product_variants')->where('id', $variant)->where('custom_configuration', true)->exists() && DB::table('fulfillment_packaging')->where('merchant_id', $merchant)->where('product_id', $product)->where('variant_key', $variant)->exists() ? $variant : 0;
        if (DB::table('fulfillment_packaging')->where('merchant_id', $merchant)->where('product_id', $product)->where('variant_key', $key)->count() !== 2) {
            throw ValidationException::withMessages(['packaging' => 'Perlu pengaturan kemasan Dine-in/Takeaway untuk produk ini.']);
        }
        $row = DB::table('fulfillment_packaging')->where('merchant_id', $merchant)->where('product_id', $product)->where('variant_key', $key)->where('fulfillment', $mode)->first();
        if (! $row) {
            throw ValidationException::withMessages(['packaging' => 'Perlu pengaturan kemasan Dine-in/Takeaway untuk produk ini.']);
        }
        if (! $row->inventory_item_id) {
            return null;
        }
        $i = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $row->inventory_item_id)->whereNull('archived_at')->first();
        if (! $i) {
            throw ValidationException::withMessages(['packaging' => 'Kemasan untuk jenis pesanan ini tidak tersedia.']);
        }

        abort_if($i->is_asset && (int) $i->stock_units === 0 && ((int) $i->asset_maintenance + (int) $i->asset_damaged + (int) $i->asset_missing) > 0, 422, 'Aset kemasan tidak tersedia dalam kondisi baik.');

        return ['id' => $i->id, 'name' => $i->name.($i->size ? ' · '.$i->size : ''), 'quantity' => $row->quantity, 'price_minor' => null, 'cost_minor' => null, 'extra_price_minor' => $row->price_included ? 0 : $this->amount($i->selling_price ?? 0, $row->quantity), 'extra_cost_minor' => 0, 'master_cost' => $i->cost_price, 'is_asset' => (bool) $i->is_asset, 'use_master_price' => true, 'price_included' => (bool) $row->price_included];
    }

    public function amount(string|int|float $price, string|int|float $quantity): int
    {
        return app(InventoryValuation::class)->amount((string) $price, (string) $quantity);
    }
}
