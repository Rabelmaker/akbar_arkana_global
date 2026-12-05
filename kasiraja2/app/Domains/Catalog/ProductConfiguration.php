<?php

namespace App\Domains\Catalog;

use App\Domains\Operations\FulfillmentPackaging;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductConfiguration
{
    public static function packagingRules(string $prefix): array
    {
        return [$prefix => ['sometimes', 'array', 'list', 'max:100'], $prefix.'.*' => ['array:inventory_item_id,quantity,selling_price,cost_price,use_master_price,price_included,fulfillment'],
            $prefix.'.*.fulfillment' => ['sometimes', 'in:dine_in,takeaway'],
            $prefix.'.*.inventory_item_id' => ['present', 'nullable', 'integer', 'min:1'],
            $prefix.'.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0.0001,9999999999.9999'],
            $prefix.'.*.use_master_price' => ['sometimes', 'boolean'],
            $prefix.'.*.price_included' => ['sometimes', 'boolean'],
            $prefix.'.*.cost_price' => ['nullable', 'decimal:0,2', 'between:0,9999999999.99'],
            $prefix.'.*.selling_price' => ['nullable', 'decimal:0,2', 'between:0,9999999999.99']];
    }

    public function read(int $tenant, int $merchant, int $product): array
    {
        $variants = DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product)->orderBy('id')->get();
        $packing = DB::table('variant_packaging')->where('merchant_id', $merchant)->whereIn('product_variant_id', $variants->pluck('id'))->get()->groupBy('product_variant_id');

        $recipe = DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')->where('r.merchant_id', $merchant)->where('r.product_id', $product)->whereNull('r.archived_at')->get(['r.quantity', 'i.cost_price', 'i.archived_at']);
        $recipeCost = $recipe->isEmpty() || $recipe->contains(fn ($c) => $c->cost_price === null || $c->archived_at !== null) ? null : $recipe->sum(fn ($c) => app(FulfillmentPackaging::class)->amount($c->cost_price, $c->quantity));

        return ['recipe_cost_minor' => $recipeCost, 'packaging' => app(FulfillmentPackaging::class)->rows($merchant, $product),
            'variants' => $variants->map(fn ($variant) => ['id' => $variant->id, 'name' => $variant->name, 'sku' => $variant->sku, 'barcode' => $variant->barcode,
                'photo_url' => $variant->photo_key ? '/api/v1/product-gallery/'.$merchant.'/'.$product.'/media/'.$variant->photo_key.'/large' : null, 'selling_price' => $variant->selling_price, 'cost_price' => $variant->cost_price, 'is_active' => (bool) $variant->is_active, 'custom_configuration' => (bool) $variant->custom_configuration,
                'packaging' => app(FulfillmentPackaging::class)->rows($merchant, $product, $variant->id)])->all(),
            'group_ids' => DB::table('product_addon_groups')->where('tenant_id', $tenant)->where('product_id', $product)->whereIn('group_id', DB::table('addon_groups')->select('id')->whereNull('deleted_at'))->pluck('group_id')->all()];
    }

    private function rows($rows): array
    {
        return $rows->map(fn ($row) => ['inventory_item_id' => $row->inventory_item_id, 'quantity' => $row->quantity, 'selling_price' => $row->selling_price, 'cost_price' => $row->cost_price, 'use_master_price' => (bool) $row->use_master_price, 'price_included' => (bool) $row->price_included])->all();
    }

    public function save(int $tenant, int $merchant, int $product, array $data): void
    {
        if (array_key_exists('packaging', $data)) {
            $this->packaging($merchant, $product, null, $data['packaging']);
        }
        if (array_key_exists('variants', $data)) {
            $existing = DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $submitted = array_map('intval', array_filter(array_column($data['variants'], 'id')));
            if (array_diff($existing, $submitted) || array_diff($submitted, $existing)) {
                throw ValidationException::withMessages(['variants' => 'Pertahankan varian yang sudah ada; nonaktifkan varian yang tidak dipakai.']);
            }
            foreach ($data['variants'] as $index => $variant) {
                try {
                    if (! array_key_exists('custom_configuration', $variant) && ! empty($variant['packaging'])) {
                        $variant['custom_configuration'] = true;
                    }
                    $row = app(ProductVariants::class)->persist($tenant, $merchant, $product, $variant, $variant['id'] ?? null);
                    if ($row['custom_configuration'] && array_key_exists('packaging', $variant)) {
                        $this->packaging($merchant, $product, $row['id'], $variant['packaging']);
                    }
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $key => $messages) {
                        $errors['configuration.variants.'.$index.'.'.$key] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }
        }
        if (array_key_exists('group_ids', $data)) {
            $query = DB::table('product_addon_groups')->where('tenant_id', $tenant)->where('product_id', $product);
            $old = $query->pluck('group_id')->all();
            $groups = DB::table('addon_groups')->whereNull('deleted_at')->where('tenant_id', $tenant)->whereIn('id', $data['group_ids'])->get();
            if ($groups->count() !== count($data['group_ids']) || $groups->contains(fn ($group) => ! $group->is_active && ! in_array($group->id, $old))) {
                throw ValidationException::withMessages(['group_ids' => 'Pilih grup add-on aktif milik tenant ini.']);
            }
            $query->delete();
            foreach ($data['group_ids'] as $id) {
                DB::table('product_addon_groups')->insert(['tenant_id' => $tenant, 'product_id' => $product, 'group_id' => $id]);
            }
        }
    }

    private function packaging(int $merchant, int $product, ?int $variant, array $rows): void
    {
        if (collect($rows)->contains(fn ($row) => isset($row['fulfillment']))) {
            app(FulfillmentPackaging::class)->save($merchant, $product, $variant ?? 0, $rows);

            return;
        }
        $ids = array_column($rows, 'inventory_item_id');
        $query = DB::table($variant === null ? 'product_packaging' : 'variant_packaging')->where('merchant_id', $merchant)
            ->where($variant === null ? 'product_id' : 'product_variant_id', $variant ?? $product);
        $previous = $query->pluck('inventory_item_id')->all();
        $items = DB::table('inventory_items')->where('merchant_id', $merchant)->where('kind', 'packaging')->whereIn('id', $ids)->get();
        if ($items->count() !== count($ids) || count(array_unique($ids)) !== count($ids) || $items->contains(fn ($item) => $item->archived_at !== null && ! in_array($item->id, $previous))) {
            throw ValidationException::withMessages(['packaging' => 'Pilih alat dan kemasan aktif dari toko ini.']);
        }
        $query->delete();
        foreach ($rows as $row) {
            if (! empty($row['use_master_price'])) {
                $row['selling_price'] = null;
                $row['cost_price'] = null;
            }
            DB::table($variant === null ? 'product_packaging' : 'variant_packaging')->insert([
                ...$row, 'merchant_id' => $merchant, $variant === null ? 'product_id' : 'product_variant_id' => $variant ?? $product]);
        }
    }
}
