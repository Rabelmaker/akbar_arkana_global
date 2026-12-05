<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Kitchen
{
    private function order(int $merchant, int $order): object
    {
        return DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();
    }

    public function index(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'kitchen.view');
        $r->validate(['history' => 'sometimes|boolean']);
        $history = $r->boolean('history');
        $query = DB::table('sales_orders')->where('merchant_id', $merchant)->where('payment_status', 'paid');
        if ($history) {
            $query->where(fn ($q) => $q->whereNotNull('kitchen_completed_at')->orWhereIn('status', ['ready', 'completed']))->orderByDesc('kitchen_completed_at')->orderByDesc('id');
        } else {
            $query->whereNull('kitchen_completed_at')->whereIn('status', ['queued', 'preparing'])->orderBy('paid_at');
        }
        $orders = $query->paginate(20);
        $orders->through(fn ($o) => $this->view($o));

        return $orders;
    }

    private function view(object $o): array
    {
        return ['kitchen_completed_at' => $o->kitchen_completed_at, 'kitchen_version' => $o->kitchen_version, 'id' => $o->id, 'customer_name' => $o->customer_name, 'table_name' => $o->table_name, 'fulfillment' => $o->fulfillment, 'status' => $o->status, 'notes' => $o->notes, 'created_at' => $o->created_at, 'received_at' => $o->paid_at ?? $o->created_at, 'lines' => DB::table('sales_order_lines')->where('order_id', $o->id)->orderBy('id')->get(['id', 'product_name', 'variant_name', 'packaging_name', 'quantity', 'ready_quantity', 'kitchen_version', 'addons'])->map(function ($l) {
            $l->addons = collect(json_decode($l->addons ?? '[]', true))->map(fn ($a) => ['name' => $a['name'], 'group_name' => $a['group_name'] ?? null])->all();

            return $l;
        })];
    }

    public function complete(Request $r, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'kitchen.update');
        $d = $r->validate(['version' => 'required|integer|min:0']);

        return DB::transaction(function () use ($r, $merchant, $order, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $o = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            abort_unless((int) $o->kitchen_version === $d['version'], 409, 'Pesanan berubah. Muat ulang antrean.');
            abort_unless($o->payment_status === 'paid' && in_array($o->status, ['queued', 'preparing']) && $o->kitchen_completed_at === null, 409, 'Pesanan sudah selesai atau tidak dapat diubah dari dapur.');
            DB::table('sales_order_lines')->where('order_id', $order)->update(['ready_quantity' => DB::raw('quantity'), 'kitchen_version' => DB::raw('kitchen_version + 1')]);
            DB::table('sales_orders')->where('id', $order)->update(['status' => 'ready', 'kitchen_completed_at' => now('UTC'), 'kitchen_version' => $o->kitchen_version + 1, 'updated_at' => now('UTC')]);
            app(SplitPayments::class)->event($order, 'ready', 'Dapur selesai menyiapkan seluruh pesanan', $r->user()->id);

            return response()->json($this->view($this->order($merchant, $order)));
        });
    }

    public function ticket(Request $r, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'kitchen.print');

        return DB::transaction(function () use ($merchant, $order) {
            $o = $this->order($merchant, $order);
            abort_unless($o->payment_status === 'paid' && $o->status !== 'cancelled', 409, 'Tiket hanya untuk pesanan lunas.');
            $count = DB::table('sales_orders')->where('id', $order)->lockForUpdate()->value('kitchen_print_count');
            DB::table('sales_orders')->where('id', $order)->increment('kitchen_print_count');

            return response()->view('kitchen-ticket', ['width' => app(ReceiptPaper::class)->width($merchant), 'order' => $this->view($o), 'reprint' => $count > 0, 'store' => DB::table('merchants')->where('id', $merchant)->value('name')])->header('Cache-Control', 'private,no-store')->header('X-Robots-Tag', 'noindex,nofollow');
        });
    }
}
