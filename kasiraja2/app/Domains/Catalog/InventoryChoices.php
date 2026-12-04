<?php

namespace App\Domains\Catalog;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryChoices
{
    public function __invoke(Request $request, int $merchant)
    {
        app(CatalogAccess::class)->tenant($request, $merchant);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'ids' => ['sometimes', 'array', 'max:500'], 'ids.*' => ['integer', 'min:1']]);
        $items = DB::table('inventory_items')->where('merchant_id', $merchant)->whereIn('kind', ['ingredients', 'packaging'])
            ->where(function ($query) use ($data) {
                $query->where(fn ($q) => $q->whereNull('archived_at')->where('name', 'like', '%'.($data['q'] ?? '').'%'))->orWhereIn('id', $data['ids'] ?? []);
            })
            ->orderBy('name')->limit(600)->get(['id', 'name', 'unit', 'kind', 'size', 'is_asset', 'archived_at', 'selling_price', 'cost_price']);

        return response()->json(['inventory' => $items, 'units' => DB::table('inventory_units')->orderBy('name')->get()]);
    }
}
