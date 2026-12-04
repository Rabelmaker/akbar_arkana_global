<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackagingOptions
{
    public function forVariants(int $merchant, array $variants): array
    {
        $rows = $this->query('variant_packaging', $merchant)->join('product_variants as v', 'v.id', '=', 'p.product_variant_id')
            ->where('v.custom_configuration', true)->whereIn('p.product_variant_id', $variants)->get()->groupBy('product_variant_id');

        return $rows->map(fn ($items) => $items->filter(fn ($row) => $row->archived_at === null)->map(fn ($row) => $this->resource($row))->values()->all())->all();
    }

    public function forProducts(int $merchant, array $products): array
    {
        return $this->query('product_packaging', $merchant)->whereIn('p.product_id', $products)->whereNull('i.archived_at')->get()->groupBy('product_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => $this->resource($row))->all())->all();
    }

    private function query(string $table, int $merchant)
    {
        return DB::table($table.' as p')->join('inventory_items as i', 'i.id', '=', 'p.inventory_item_id')
            ->where('p.merchant_id', $merchant)->where('i.merchant_id', $merchant)->where('i.kind', 'packaging')->orderBy('i.name')->orderBy('i.id')
            ->select('p.*', 'i.id as inventory_id', 'i.name', 'i.size', 'i.is_asset', 'i.stock_units', 'i.archived_at', 'i.selling_price as master_sale', 'i.cost_price as master_cost');
    }

    private function resource(object $row): array
    {
        $extra = $row->use_master_price && ! $row->price_included;

        return ['id' => $row->inventory_id, 'name' => $row->name.($row->size ? ' · '.$row->size : ''), 'quantity' => $row->quantity,
            'price_minor' => $row->use_master_price || $row->selling_price === null ? null : CashAmounts::minor($row->selling_price),
            'cost_minor' => $row->use_master_price || $row->cost_price === null ? null : CashAmounts::minor($row->cost_price),
            'extra_price_minor' => $extra ? $this->amount($row->master_sale, $row->quantity) : 0,
            'extra_cost_minor' => $extra ? ($row->master_cost === null ? null : $this->amount($row->master_cost, $row->quantity)) : 0,
            'use_master_price' => (bool) $row->use_master_price, 'price_included' => (bool) $row->price_included,
            'is_asset' => (bool) $row->is_asset, 'stock_units' => (int) $row->stock_units];
    }

    private function amount(string|int|float $price, string|int|float $quantity): int
    {
        $minor = CashAmounts::minor($price);
        [$whole, $fraction] = array_pad(explode('.', (string) $quantity, 2), 2, '');
        if ($minor > 0 && (int) $whole > intdiv(CashAmounts::MAX_MINOR, $minor)) {
            throw ValidationException::withMessages(['packaging' => 'Biaya kemasan melebihi batas nominal.']);
        }
        $total = $minor * (int) $whole + intdiv($minor * (int) str_pad($fraction, 4, '0') + 5000, 10000);
        if ($total > CashAmounts::MAX_MINOR) {
            throw ValidationException::withMessages(['packaging' => 'Biaya kemasan melebihi batas nominal.']);
        }

        return $total;
    }
}
