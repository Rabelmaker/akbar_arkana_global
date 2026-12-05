<?php

namespace App\Domains\Operations;

use App\Events\OrderChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderNotifications
{
    public function index(Request $request, int $merchant)
    {
        app(CashAccess::class)->merchant($request, $merchant, 'orders.view');
        $data = $request->validate(['after' => ['sometimes', 'integer', 'min:0']]);
        $query = DB::table('order_status_events as event')->join('sales_orders as sale', 'sale.id', '=', 'event.order_id')->where('sale.merchant_id', $merchant)->whereIn('event.status', ['awaiting_payment', 'awaiting_verification']);
        $last = (int) DB::table('order_notification_reads')->where('merchant_id', $merchant)->where('user_id', $request->user()->id)->value('last_event_id');
        $cursor = (int) (clone $query)->max('event.id');
        $unread = (clone $query)->where('event.id', '>', $last)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_notification_receipts')->whereColumn('event_id', 'event.id')->where('user_id', $request->user()->id))->count();
        $readIds = DB::table('order_notification_receipts')->where('user_id', $request->user()->id)->whereIn('event_id', (clone $query)->select('event.id'))->pluck('event_id')->all();
        $rows = (clone $query)->where('event.id', '>', $last)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_notification_receipts')->whereColumn('event_id', 'event.id')->where('user_id', $request->user()->id))->when(isset($data['after']), fn ($q) => $q->where('event.id', '>', $data['after']))->orderByDesc('event.id')->limit(50)->get(['event.id', 'event.order_id', 'event.status', 'event.created_at', 'sale.customer_name', 'sale.total_minor'])->map(function ($row) use ($readIds, $last) {
            $row->read = (int) $row->id <= $last || in_array($row->id, $readIds, true);

            return $row;
        });

        return response()->json(['cursor' => $cursor, 'unread' => $unread, 'records' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $merchant)
    {
        app(CashAccess::class)->merchant($request, $merchant, 'orders.view');
        $data = $request->validate(['cursor' => ['required', 'integer', 'min:0'], 'order_id' => ['sometimes', 'integer', 'min:1']]);
        if (isset($data['order_id'])) {
            DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $data['order_id'])->firstOrFail();
        }
        $events = DB::table('order_status_events as e')->join('sales_orders as o', 'o.id', '=', 'e.order_id')->where('o.merchant_id', $merchant)->whereIn('e.status', ['awaiting_payment', 'awaiting_verification'])->where('e.id', '<=', $data['cursor'])->when(isset($data['order_id']), fn ($q) => $q->where('o.id', $data['order_id']))->pluck('e.id');
        foreach ($events->chunk(200) as $chunk) {
            DB::table('order_notification_receipts')->insertOrIgnore($chunk->map(fn ($id) => ['user_id' => $request->user()->id, 'event_id' => $id, 'read_at' => now()])->all());
        }

        if (config('broadcasting.default') !== 'null') {
            OrderChanged::dispatch($merchant, (int) ($data['order_id'] ?? 0), 0);
        }

        return response()->noContent();
    }
}
