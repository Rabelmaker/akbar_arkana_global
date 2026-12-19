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
        $view = ['kitchen_completed_at' => $o->kitchen_completed_at, 'kitchen_version' => $o->kitchen_version, 'id' => $o->id, 'customer_name' => $o->customer_name, 'table_name' => $o->table_name, 'fulfillment' => $o->fulfillment, 'status' => $o->status, 'notes' => $o->notes, 'created_at' => $o->created_at, 'received_at' => $o->paid_at ?? $o->created_at, 'lines' => DB::table('sales_order_lines')->where('order_id', $o->id)->orderBy('id')->get(['id', 'product_name', 'variant_name', 'packaging_name', 'quantity', 'ready_quantity', 'kitchen_version', 'addons'])->map(function ($l) use ($o) {
            if (in_array($o->status, ['ready', 'completed'])) {
                $l->ready_quantity = $l->quantity;
            }
            $l->addons = collect(json_decode($l->addons ?? '[]', true))->map(fn ($a) => ['name' => $a['name'], 'group_name' => $a['group_name'] ?? null])->all();

            return $l;
        })];

        return [...$view, 'preparation' => app(SplitPayments::class)->readiness($view['lines'])];
    }

    public function progress(Request $r, int $merchant, int $order, int $line)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'kitchen.update');
        $d = $r->validate(['ready_quantity' => 'required|integer|min:0', 'version' => 'required|integer|min:0']);

        return DB::transaction(function () use ($r, $merchant, $order, $line, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $o = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            $l = DB::table('sales_order_lines')->where('order_id', $order)->where('id', $line)->lockForUpdate()->firstOrFail();
            if ((int) $l->kitchen_version !== (int) $d['version']) {
                return response()->json(['message' => 'Progres berubah. Gunakan data terbaru.', 'order' => $this->view($o)], 409);
            }
            abort_unless($o->payment_status === 'paid' && in_array($o->status, ['queued', 'preparing']) && $o->kitchen_completed_at === null, 409, 'Pesanan tidak dapat diubah dari dapur.');
            abort_if($d['ready_quantity'] > $l->quantity, 422, 'Jumlah siap melebihi jumlah pesanan.');
            if ((int) $l->ready_quantity !== (int) $d['ready_quantity']) {
                DB::table('sales_order_lines')->where('id', $line)->update(['ready_quantity' => $d['ready_quantity'], 'kitchen_version' => $l->kitchen_version + 1]);
                $status = $d['ready_quantity'] > 0 ? 'preparing' : $o->status;
                DB::table('sales_orders')->where('id', $order)->update(['status' => $status, 'kitchen_version' => $o->kitchen_version + 1, 'updated_at' => now('UTC')]);
                app(SplitPayments::class)->event($order, $status, $l->product_name.': '.$l->ready_quantity.' → '.$d['ready_quantity'].' / '.$l->quantity.' siap', $r->user()->id);
            }

            return response()->json($this->view($this->order($merchant, $order)));
        });
    }

    public function complete(Request $r, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'kitchen.update');
        $d = $r->validate(['version' => 'required|integer|min:0']);

        return DB::transaction(function () use ($r, $merchant, $order, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $o = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            if ((int) $o->kitchen_version !== (int) $d['version']) {
                return response()->json(['message' => 'Pesanan berubah. Gunakan data terbaru.', 'order' => $this->view($o)], 409);
            }
            abort_unless($o->payment_status === 'paid' && in_array($o->status, ['queued', 'preparing']) && $o->kitchen_completed_at === null, 409, 'Pesanan sudah selesai atau tidak dapat diubah dari dapur.');
            abort_if(DB::table('sales_order_lines')->where('order_id', $order)->whereColumn('ready_quantity', '<', 'quantity')->exists(), 409, 'Masih ada porsi yang belum siap.');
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
