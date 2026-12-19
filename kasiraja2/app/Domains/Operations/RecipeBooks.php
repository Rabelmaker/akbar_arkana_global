<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\CatalogAccess;
use App\Support\PageSize;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
            ->get(['r.product_id', 'r.inventory_item_id', 'r.quantity', 'r.input_quantity', 'r.input_unit', 'r.conversion_factor', 'i.name', 'i.unit', 'i.cost_price', 'i.archived_at'])->groupBy('product_id');
        $products->through(fn ($product) => [...(array) $product, 'components' => $components->get($product->id, collect())->values()]);

        return response()->json($products);
    }

    public function show(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);
        $record = DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('type', 'recipe')->where('id', $product)->firstOrFail(['id', 'name']);
        $components = DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')
            ->where('r.merchant_id', $merchant)->where('r.product_id', $product)->where('i.kind', 'ingredients')->whereNull('r.archived_at')
            ->get(['r.inventory_item_id', 'r.quantity', 'r.input_quantity', 'r.input_unit', 'r.conversion_factor', 'i.name', 'i.unit', 'i.cost_price']);

        return response()->json([...(array) $record, 'components' => $components]);
    }

    public function preview(Request $request, int $merchant)
    {
        $this->access->tenant($request, $merchant);
        $d = $request->validate(['components' => 'required|array|max:100', 'components.*.inventory_item_id' => 'required|integer|distinct', 'components.*.quantity' => 'required|numeric|gt:0|max:999999999', 'components.*.input_unit' => 'nullable|string|max:40']);
        $items = DB::table('inventory_items')->where('merchant_id', $merchant)->where('kind', 'ingredients')->whereNull('archived_at')->whereIn('id', array_column($d['components'], 'inventory_item_id'))->get()->keyBy('id');
        $total = BigDecimal::zero();
        $complete = true;
        $components = [];
        foreach ($d['components'] as $c) {
            $item = $items->get($c['inventory_item_id']);
            abort_unless($item, 404);
            $quantity = app(InventoryValuation::class)->quantity($item, (string) $c['quantity'], $c['input_unit'] ?? $item->unit);
            $amount = $item->cost_price === null ? null : BigDecimal::of((string) $item->cost_price)->multipliedBy($quantity)->multipliedBy(100);
            if ($amount === null) {
                $complete = false;
            } else {
                $total = $total->plus($amount);
            }$components[] = ['inventory_item_id' => $item->id, 'base_quantity' => $quantity, 'cost_minor' => $amount?->toScale(0, RoundingMode::HalfUp)->toInt()];
        }

        return ['components' => $components, 'total_minor' => $complete ? $total->toScale(0, RoundingMode::HalfUp)->toInt() : null, 'complete' => $complete];
    }

    public function save(Request $request, int $merchant, int $product)
    {
        $tenant = $this->access->tenant($request, $merchant);

        return DB::transaction(function () use ($request, $merchant, $product, $tenant) {
            $this->access->lockTenant($request, $merchant, $tenant);
            DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('type', 'recipe')->where('id', $product)->firstOrFail();
            $data = $request->validate(['components' => 'present|array|max:100', 'components.*' => 'array:inventory_item_id,quantity,input_quantity,input_unit', 'components.*.inventory_item_id' => ['required', 'integer', 'distinct', Rule::exists('inventory_items', 'id')->where('merchant_id', $merchant)->where('kind', 'ingredients')->whereNull('archived_at')], 'components.*.quantity' => 'required|numeric|gt:0|max:999999999', 'components.*.input_quantity' => 'sometimes|numeric|gt:0|max:999999999', 'components.*.input_unit' => 'sometimes|string|max:40']);
            $converted = [];
            foreach ($data['components'] as $c) {
                $item = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $c['inventory_item_id'])->firstOrFail();
                $unit = $c['input_unit'] ?? $item->unit;
                $input = (string) ($c['input_quantity'] ?? $c['quantity']);
                $v = app(InventoryValuation::class);
                $quantity = $v->quantity($item, $input, $unit);
                abort_if(BigDecimal::of($quantity)->isGreaterThan('9999999999.9999'), 422, 'Jumlah resep melebihi batas.');
                $converted[] = ['inventory_item_id' => $item->id, 'quantity' => $quantity, 'input_quantity' => $input, 'input_unit' => $unit, 'conversion_factor' => $v->factor($item, $unit)];
            }
            DB::table('recipe_components')->where('merchant_id', $merchant)->where('product_id', $product)->delete();
            foreach ($converted as $component) {
                DB::table('recipe_components')->insert([...$component, 'merchant_id' => $merchant, 'product_id' => $product, 'created_at' => now(), 'updated_at' => now()]);
            }

            return response()->json(['product_id' => $product, 'components' => $converted]);
        }, 3);
    }
}
