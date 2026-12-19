<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;

class ReturnedCosts
{
    public function orders(int $merchant): array
    {
        $orders = DB::table('sales_orders')->where('merchant_id', $merchant)->where('payment_status', 'refunded')->get(['id', 'stock_snapshot']);
        if ($orders->isEmpty()) {
            return [];
        }
        $marked = DB::table('sales_order_lines')->whereIn('order_id', $orders->pluck('id'))->get(['order_id', 'cost_snapshot'])->filter(fn ($line) => ! empty(json_decode($line->cost_snapshot ?? 'null', true)['stock_returned_at']))->pluck('order_id')->all();
        $stockIds = $orders->flatMap(fn ($o) => array_keys(json_decode($o->stock_snapshot ?? '{}', true) ?? []))->unique();
        $tracked = DB::table('inventory_items')->where('merchant_id', $merchant)->whereIn('id', $stockIds)->where('is_asset', false)->pluck('id')->all();
        $movements = DB::table('inventory_movements as m')->join('inventory_items as i', 'i.id', '=', 'm.inventory_item_id')->where('i.merchant_id', $merchant)->whereIn('m.note', $orders->map(fn ($o) => 'Pengembalian POS #'.$o->id))->get(['m.inventory_item_id', 'm.note', 'm.delta_units'])->groupBy('note');
        foreach ($orders as $o) {
            $stock = json_decode($o->stock_snapshot ?? '{}', true) ?? [];
            $keys = array_intersect(array_keys($stock), $tracked);
            $entries = $movements->get('Pengembalian POS #'.$o->id, collect());
            if ($keys && collect($keys)->every(fn ($id) => $entries->contains(fn ($m) => (int) $m->inventory_item_id === (int) $id && (int) $m->delta_units === (int) $stock[$id]))) {
                $marked[] = $o->id;
            }
        }

        return array_values(array_unique($marked));
    }
}
