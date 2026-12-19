<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleStock
{
    public function apply(int $merchant, int $user, int $order, array $stock, bool $restore = false): void
    {
        ksort($stock);
        if (! $restore) {
            app(InventoryValuation::class)->finalize($order);
        }
        foreach ($stock as $item => $units) {
            $query = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $item);
            $inventory = (clone $query)->lockForUpdate()->firstOrFail();
            if (! $restore && $inventory->archived_at !== null) {
                throw ValidationException::withMessages(['items' => 'Bahan atau kemasan '.$inventory->name.' sudah diarsipkan.']);
            }
            if ($inventory->is_asset) {
                continue;
            }
            $delta = $restore ? $units : -$units;
            $balance = (int) $inventory->stock_units + $delta;
            if (! $restore && $balance < app(StockReservations::class)->held((int) $item)) {
                throw ValidationException::withMessages(['items' => 'Stok '.$inventory->name.' sedang dicadangkan pelanggan lain.']);
            }
            if ($balance < 0 || $balance > 99999999999999) {
                throw ValidationException::withMessages(['items' => 'Stok '.$inventory->name.' tidak mencukupi atau melebihi batas.']);
            }
            $original = $restore ? DB::table('inventory_movements')->where('inventory_item_id', $item)->where('note', 'Penjualan POS #'.$order)->first() : null;
            $valuation = app(InventoryValuation::class)->move($inventory, $delta, $original?->value_delta === null ? null : ltrim($original->value_delta, '-'));

            DB::table('inventory_movements')->insert([
                ...$valuation, 'inventory_item_id' => $item, 'user_id' => $user,
                'request_id' => bin2hex(random_bytes(16)), 'delta_units' => $delta, 'balance_units' => $balance,
                'unit' => $inventory->unit, 'note' => ($restore ? 'Pengembalian POS #' : 'Penjualan POS #').$order,
                'created_at' => now('UTC'),
            ]);
        }
        if ($restore) {
            foreach (DB::table('sales_order_lines')->where('order_id', $order)->whereNotNull('cost_snapshot')->get() as $line) {
                $snapshot = json_decode($line->cost_snapshot, true);
                if (is_array($snapshot)) {
                    $snapshot['stock_returned_at'] = now('UTC')->toIso8601String();
                    DB::table('sales_order_lines')->where('id', $line->id)->update(['cost_snapshot' => json_encode($snapshot)]);
                }
            }
        }
    }
}
