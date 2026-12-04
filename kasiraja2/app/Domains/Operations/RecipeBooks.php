<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\CatalogAccess;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecipeBooks
{
    public function __construct(private CatalogAccess $access) {}

    public function index(Request $request, int $merchant)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $products = DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('type', 'recipe')->where('name', 'like', '%'.($data['search'] ?? '').'%')
            ->whereIn('id', DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')->select('r.product_id')->where('r.merchant_id', $merchant)->where('i.kind', 'ingredients')->whereNull('r.archived_at'))
            ->orderBy('name')->paginate(PageSize::get(), ['id', 'name']);
        $components = DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')->where('r.merchant_id', $merchant)
            ->whereIn('r.product_id', $products->pluck('id'))->where('i.kind', 'ingredients')->whereNull('r.archived_at')
            ->get(['r.product_id', 'r.inventory_item_id', 'r.quantity', 'i.name', 'i.unit', 'i.archived_at'])->groupBy('product_id');
        $products->through(fn ($product) => [...(array) $product, 'components' => $components->get($product->id, collect())->values()]);

        return response()->json($products);
    }

    public function show(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $record = DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('type', 'recipe')->where('id', $product)->firstOrFail(['id', 'name']);
        $components = DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')
            ->where('r.merchant_id', $merchant)->where('r.product_id', $product)->where('i.kind', 'ingredients')->whereNull('r.archived_at')
            ->get(['r.inventory_item_id', 'r.quantity', 'i.name', 'i.unit']);

        return response()->json([...(array) $record, 'components' => $components]);
    }

    public function save(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);

        return DB::transaction(function () use ($request, $merchant, $product, $tenant) {
            $this->access->lockTenant($request, $merchant, $tenant);
            DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('type', 'recipe')->where('id', $product)->firstOrFail();
            $data = $request->validate(['components' => ['present', 'array', 'max:100'],
                'components.*' => ['array:inventory_item_id,quantity'],
                'components.*.inventory_item_id' => ['required', 'integer', 'distinct', Rule::exists('inventory_items', 'id')->where('merchant_id', $merchant)->where('kind', 'ingredients')->whereNull('archived_at')],
                'components.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0.0001,9999999999.9999']]);
            DB::table('recipe_components')->where('merchant_id', $merchant)->where('product_id', $product)->delete();
            foreach ($data['components'] as $component) {
                DB::table('recipe_components')->insert([...$component, 'merchant_id' => $merchant, 'product_id' => $product, 'created_at' => now(), 'updated_at' => now()]);
            }

            return response()->json(['product_id' => $product, 'components' => $data['components']]);
        }, 3);
    }
}
