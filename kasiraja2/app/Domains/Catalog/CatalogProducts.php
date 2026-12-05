<?php

namespace App\Domains\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CatalogProducts
{
    public function query(int $tenant, int $merchant): Builder
    {
        $held = DB::table('stock_reservations as r')->join('sales_orders as o', 'o.id', '=', 'r.order_id')->where('o.stock_pending', true)->where('o.status', '!=', 'cancelled')->where(fn ($q) => $q->where('o.hold_locked', true)->orWhere('o.reservation_deadline', '>', now('UTC')))->groupBy('r.inventory_item_id')->selectRaw('r.inventory_item_id, SUM(r.units) as units');
        $stock = DB::table('product_stock_items as s')->leftJoinSub($held, 'reserved', fn ($j) => $j->on('reserved.inventory_item_id', '=', 's.inventory_item_id'))->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->join('products as p', 'p.id', '=', 's.product_id')->leftJoin('product_variants as v', 'v.id', '=', 's.variant_key')
            ->where('s.merchant_id', $merchant)->where(fn ($q) => $q->where(fn ($q) => $q->where('p.has_variants', false)->where('s.variant_key', 0))->orWhere(fn ($q) => $q->where('p.has_variants', true)->where('v.is_active', true)))
            ->groupBy('s.product_id')->select('s.product_id')->selectRaw('SUM(i.stock_units - COALESCE(reserved.units,0)) as units, MAX(CASE WHEN i.minimum_stock_units > 0 AND i.stock_units <= i.minimum_stock_units THEN 1 ELSE 0 END) as low_stock');

        return DB::table('products')->leftJoinSub($stock, 'product_stock', fn ($join) => $join->on('product_stock.product_id', '=', 'products.id'))
            ->join('product_categories as classification', 'classification.id', '=', 'products.category_id')
            ->leftJoin('product_categories as parent', 'parent.id', '=', 'classification.parent_id')
            ->leftJoin('merchant_products as branch', fn ($join) => $join->on('branch.product_id', '=', 'products.id')
                ->on('branch.tenant_id', '=', 'products.tenant_id')->where('branch.merchant_id', $merchant))
            ->whereNull('products.deleted_at')->where('products.tenant_id', $tenant)
            ->select('products.*', 'product_stock.units as product_stock_units', 'product_stock.low_stock as low_stock', 'classification.name as classification_name', 'classification.parent_id',
                'classification.archived_at as classification_archived_at', 'parent.name as parent_name',
                'parent.archived_at as parent_archived_at', 'branch.selling_price as branch_selling_price',
                'branch.is_available as branch_is_available');
    }

    public function resource(object $product, int $merchant): array
    {
        $data = (array) $product;
        unset($data['photo_key'], $data['tenant_id'], $data['parent_id'], $data['parent_name'], $data['classification_name'],
            $data['classification_archived_at'], $data['parent_archived_at']);
        $data['category_id'] = $product->parent_id ?? $product->category_id;
        $data['category_name'] = $product->parent_name ?? $product->classification_name;
        $data['subcategory_id'] = $product->parent_id === null ? null : $product->category_id;
        $data['subcategory_name'] = $product->parent_id === null ? null : $product->classification_name;
        $data['classification_archived'] = $product->classification_archived_at !== null || $product->parent_archived_at !== null;
        $data['selling_price'] = number_format((float) $product->selling_price, 2, '.', '');
        $data['cost_price'] = $product->cost_price === null ? null : number_format((float) $product->cost_price, 2, '.', '');
        $data['stock_units'] = $product->type === 'recipe' ? null : (int) ($product->product_stock_units ?? 0);
        $data['low_stock'] = $product->type !== 'recipe' && (bool) ($product->low_stock ?? false);
        unset($data['product_stock_units']);
        $data['has_variants'] = (bool) $product->has_variants;
        $data['is_active'] = (bool) $product->is_active;
        $data['custom_tags'] = json_decode($product->custom_tags ?? '[]', true);
        $data['is_featured'] = (bool) $product->is_featured;
        $data['is_specialty'] = (bool) $product->is_specialty;
        $data['branch_selling_price'] = $product->branch_selling_price === null
            ? null : number_format((float) $product->branch_selling_price, 2, '.', '');
        $data['branch_is_available'] = (bool) ($product->branch_is_available ?? true);
        $data['effective_selling_price'] = $data['branch_selling_price'] ?? $data['selling_price'];
        $data['effective_available'] = $data['is_active'] && $data['branch_is_available'] && ! $data['classification_archived'];

        return [...$data, ...ProductPhotos::urls($merchant, $product->id, $product->photo_key)];
    }
}
