<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;

class StockReservations
{
    public function held(int $item, ?int $except = null): int
    {
        return (int) DB::table('stock_reservations as r')->join('sales_orders as o', 'o.id', '=', 'r.order_id')->where('r.inventory_item_id', $item)->when($except, fn ($q) => $q->where('o.id', '!=', $except))->where('o.stock_pending', true)->where('o.status', '!=', 'cancelled')->where(fn ($q) => $q->where('o.hold_locked', true)->orWhere('o.reservation_deadline', '>', now('UTC')))->sum('r.units');
    }

    public function reserve(int $merchant, int $order, array $stock): void
    {
        ksort($stock);
        foreach ($stock as $item => $units) {
            $record = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $item)->lockForUpdate()->firstOrFail();
            if ($record->is_asset) {
                continue;
            }
            abort_if($record->archived_at || $record->stock_units - $this->held($item, $order) < $units, 422, 'Stok '.$record->name.' tidak cukup atau sedang dipesan pelanggan lain.');
            DB::table('stock_reservations')->insert(['order_id' => $order, 'inventory_item_id' => $item, 'units' => $units]);
        }
    }

    public function consume(object $order, int $user): void
    {
        if (! $order->stock_pending) {
            return;
        }
        DB::table('stock_reservations')->where('order_id', $order->id)->delete();
        app(SaleStock::class)->apply($order->merchant_id, $user, $order->id, json_decode($order->stock_snapshot, true, flags: JSON_THROW_ON_ERROR));
        DB::table('sales_orders')->where('id', $order->id)->update(['stock_pending' => false]);
    }

    public function expire(?int $order = null): void
    {
        $query = DB::table('sales_orders')->where('stock_pending', true)->where('hold_locked', false)->where('payment_status', 'pending')->where('reservation_deadline', '<=', now('UTC'))->where('status', '!=', 'cancelled');
        if ($order) {
            $query->where('id', $order);
        }
        foreach ($query->orderBy('id')->limit(200)->get(['id', 'merchant_id']) as $candidate) {
            DB::transaction(function () use ($candidate) {
                DB::table('merchants')->where('id', $candidate->merchant_id)->lockForUpdate()->firstOrFail();
                $o = DB::table('sales_orders')->where('id', $candidate->id)->lockForUpdate()->firstOrFail();
                if (! $o->stock_pending || $o->hold_locked || $o->payment_status !== 'pending' || $o->status === 'cancelled' || now('UTC')->lt($o->reservation_deadline)) {
                    return;
                }
                app(Loyalty::class)->reverse($o, null);
                DB::table('stock_reservations')->where('order_id', $o->id)->delete();
                DB::table('order_payment_parts')->where('order_id', $o->id)->update(['status' => 'void', 'updated_at' => now()]);
                DB::table('sales_orders')->where('id', $o->id)->update(['status' => 'cancelled', 'stock_pending' => false, 'reversal_reason' => 'Batas pembayaran 15 menit berakhir.', 'reversed_at' => now('UTC'), 'updated_at' => now('UTC')]);
                app(SplitPayments::class)->event($o->id, 'expired', 'Batas pembayaran berakhir.');
            }, 3);
        }
    }
}
