<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerOrders
{
    public function __construct(private PublicMenus $menus, private CashAccess $access, private SalePricing $pricing, private SaleStock $stock, private TenantEntitlements $entitlements) {}

    public static function trackingToken(object $record): string
    {
        return hash_hmac('sha256', 'customer-order:'.$record->public_menu_link_id.':'.$record->request_id, config('app.key'));
    }

    public function submit(Request $request, string $token)
    {
        $link = $this->menus->resolve($token);
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY], 'customer_name' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'], 'expected_total_minor' => ['required', 'integer', 'min:0', 'max:'.CashAmounts::MAX_MINOR],
            'items' => ['required', 'array', 'list', 'min:1', 'max:20'], 'items.*' => ['array:product_id,variant_id,quantity,addon_ids,packaging_id'],
            'items.*.packaging_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'min:1'], 'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'between:1,20'], 'items.*.addon_ids' => ['present', 'array', 'list', 'max:50'],
            'items.*.addon_ids.*' => ['integer', 'min:1'],
        ]);
        foreach ($data['items'] as &$item) {
            $item['product_id'] = (int) $item['product_id'];
            $item['variant_id'] = isset($item['variant_id']) ? (int) $item['variant_id'] : null;
            $item['quantity'] = (int) $item['quantity'];
            $item['addon_ids'] = array_map('intval', $item['addon_ids']);
            if (count($item['addon_ids']) !== count(array_unique($item['addon_ids']))) {
                throw ValidationException::withMessages(['items' => 'Pilihan tambahan tidak boleh berulang.']);
            }
            sort($item['addon_ids']);
        }
        unset($item);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($link, $token, $data, $hash) {
            DB::table('tenants')->where('id', $link->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $link->merchant_id)->lockForUpdate()->firstOrFail();
            $this->menus->resolve($token);
            $existing = DB::table('customer_order_requests')->where('public_menu_link_id', $link->id)->where('request_id', $data['request_id'])->first();
            if ($existing) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci pesanan sudah digunakan.');

                return response()->json($this->publicView($existing, true))->header('Cache-Control', 'no-store');
            }
            abort_if(DB::table('customer_order_requests')->where('merchant_id', $link->merchant_id)->where('status', 'pending')->count() >= 200, 429, 'Antrean sedang penuh. Silakan hubungi kasir.');
            $sale = $this->pricing->prepare($link->tenant_id, $link->merchant_id, $data['items'], false);
            $tax = app(SaleTax::class)->calculate($link->merchant_id, $sale['total']);
            $sale['total'] = $tax['total_minor'];
            $sale['tax'] = $tax;
            if ($sale['total'] !== (int) $data['expected_total_minor']) {
                return $this->changed($sale);
            }
            $record = (object) ['public_menu_link_id' => $link->id, 'request_id' => $data['request_id']];
            $id = DB::table('customer_order_requests')->insertGetId(['merchant_id' => $link->merchant_id, 'public_menu_link_id' => $link->id,
                'table_id' => $link->table_id, 'customer_name' => $data['customer_name'], 'notes' => $data['notes'] ?? null,
                'items' => json_encode($data['items'], JSON_THROW_ON_ERROR), 'lines' => json_encode($sale['lines'], JSON_THROW_ON_ERROR),
                'total_minor' => $sale['total'], 'request_id' => $data['request_id'], 'request_hash' => $hash,
                'tracking_hash' => hash('sha256', self::trackingToken($record)), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

            return response()->json($this->publicView(DB::table('customer_order_requests')->where('id', $id)->firstOrFail(), true), 201)->header('Cache-Control', 'no-store');
        }, attempts: 3);
    }

    public function track(string $token)
    {
        $record = DB::table('customer_order_requests')->where('tracking_hash', hash('sha256', $token))->firstOrFail();

        return response()->json($this->publicView($record))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(Request $request, int $merchant)
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'accepted', 'rejected'])], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = DB::table('customer_order_requests as requests')->leftJoin('sales_orders as orders', 'orders.id', '=', 'requests.order_id')
            ->leftJoin('dining_tables as tables', 'tables.id', '=', 'requests.table_id')
            ->where('requests.merchant_id', $merchant)->select('requests.*', 'tables.name as request_table_name', 'orders.status as sale_status', 'orders.payment_status as sale_payment_status', 'orders.total_minor as sale_total_minor');
        if (! empty($data['status'])) {
            $query->where('requests.status', $data['status']);
        }

        return response()->json($query->orderByDesc('requests.id')->paginate(PageSize::get())->through(fn (object $row) => $this->publicView($row, false, false)));
    }

    public function show(Request $request, int $merchant, int $customerOrder)
    {
        $this->access->merchant($request, $merchant);

        $record = DB::table('customer_order_requests')->where('merchant_id', $merchant)->where('id', $customerOrder)->firstOrFail();
        $view = $this->publicView($record);
        $items = json_decode($record->items, true, flags: JSON_THROW_ON_ERROR);
        $options = app(PackagingOptions::class)->forProducts($merchant, array_column($items, 'product_id'));
        $variantOptions = app(PackagingOptions::class)->forVariants($merchant, array_filter(array_column($items, 'variant_id')));
        foreach ($view['lines'] as $index => &$line) {
            $line['packaging_options'] = $variantOptions[$items[$index]['variant_id'] ?? 0] ?? $options[$items[$index]['product_id']] ?? [];
        }
        unset($line);

        return response()->json($view);
    }

    public function accept(Request $request, int $merchant, int $customerOrder)
    {
        $active = $this->access->merchant($request, $merchant);
        $data = $request->validate(['expected_total_minor' => ['required', 'integer', 'min:0', 'max:'.CashAmounts::MAX_MINOR], 'packaging' => ['sometimes', 'array', 'max:20'], 'packaging.*' => ['nullable', 'integer', 'min:1']]);

        return DB::transaction(function () use ($request, $merchant, $customerOrder, $active, $data) {
            DB::table('tenants')->where('id', $active->tenant_id)->lockForUpdate()->firstOrFail();
            $this->access->lock($request, $merchant);
            $record = DB::table('customer_order_requests')->where('merchant_id', $merchant)->where('id', $customerOrder)->firstOrFail();
            if ($record->status === 'accepted') {
                return response()->json($this->publicView($record));
            }
            abort_unless($record->status === 'pending', 409, 'Permintaan sudah ditolak.');
            $shift = DB::table('cashier_shifts')->where('merchant_id', $merchant)->where('active_user_id', $request->user()->id)->first();
            abort_unless($shift, 409, 'Buka shift kasir terlebih dahulu.');
            // Publication may be revoked after submission; existing requests remain reviewable.
            abort_unless($this->entitlements->catalogWritable($active->tenant_id), 403, 'Langganan belum aktif.');
            $table = $record->table_id ? DB::table('dining_tables')->where('merchant_id', $merchant)->where('id', $record->table_id)->whereNull('archived_at')->firstOrFail() : null;
            $items = json_decode($record->items, true, flags: JSON_THROW_ON_ERROR);
            foreach ($items as $index => &$item) {
                $item['packaging_id'] = $data['packaging'][$index] ?? ($item['packaging_id'] ?? null);
            }
            unset($item);
            $sale = $this->pricing->prepare($active->tenant_id, $merchant, $items);
            $subtotal = $sale['total'];
            $tax = app(SaleTax::class)->calculate($merchant, $subtotal);
            $sale['total'] = $tax['total_minor'];
            $sale['tax'] = $tax;
            if ($sale['total'] !== (int) $data['expected_total_minor']) {
                return $this->changed($sale);
            }
            $id = DB::table('sales_orders')->insertGetId(['merchant_id' => $merchant, 'user_id' => $request->user()->id, 'cashier_name' => $request->user()->name,
                'opened_shift_id' => $shift->id, 'loyalty_rule' => json_encode(app(Loyalty::class)->rule($merchant), JSON_THROW_ON_ERROR), 'customer_name' => $record->customer_name, 'table_id' => $table?->id, 'table_name' => $table?->name,
                ...$tax, 'bill_snapshot' => json_encode(app(SaleBill::class)->snapshot($merchant), JSON_THROW_ON_ERROR),
                'method' => 'cash', 'total_minor' => $sale['total'], 'subtotal_minor' => $subtotal, 'notes' => $record->notes,
                'stock_snapshot' => json_encode($sale['stock'], JSON_THROW_ON_ERROR), 'request_id' => substr(hash('sha256', 'qr:'.$record->id), 0, 32),
                'request_hash' => $record->request_hash, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach ($sale['lines'] as $line) {
                DB::table('sales_order_lines')->insert(['order_id' => $id, ...$line]);
            }
            $this->stock->apply($merchant, $request->user()->id, $id, $sale['stock']);
            DB::table('customer_order_requests')->where('id', $record->id)->update(['status' => 'accepted', 'order_id' => $id, 'reviewed_by' => $request->user()->id, 'updated_at' => now('UTC')]);

            return response()->json($this->publicView(DB::table('customer_order_requests')->where('id', $record->id)->firstOrFail()));
        }, attempts: 3);
    }

    public function reject(Request $request, int $merchant, int $customerOrder)
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $merchant, $customerOrder, $data) {
            $this->access->lock($request, $merchant);
            $record = DB::table('customer_order_requests')->where('merchant_id', $merchant)->where('id', $customerOrder)->firstOrFail();
            abort_if($record->status === 'accepted', 409, 'Pesanan sudah diterima; gunakan pembatalan pesanan.');
            if ($record->status === 'pending') {
                DB::table('customer_order_requests')->where('id', $record->id)->update(['status' => 'rejected', 'rejection_reason' => $data['reason'], 'reviewed_by' => $request->user()->id, 'updated_at' => now('UTC')]);
            }

            return response()->json($this->publicView(DB::table('customer_order_requests')->where('id', $record->id)->firstOrFail()));
        }, attempts: 3);
    }

    private function changed(array $sale)
    {
        return response()->json(['code' => 'sale_price_changed', 'message' => 'Harga berubah. Periksa total terbaru sebelum mengonfirmasi.', 'total_minor' => $sale['total'], ...($sale['tax'] ?? []),
            'lines' => array_map(fn (array $line) => ['product_name' => $line['product_name'], 'quantity' => $line['quantity'], 'unit_minor' => $line['unit_minor']], $sale['lines'])], 409);
    }

    private function publicView(object $record, bool $includeToken = false, bool $details = true): array
    {
        $order = ! $details && $record->order_id ? (object) ['status' => $record->sale_status, 'payment_status' => $record->sale_payment_status, 'total_minor' => $record->sale_total_minor]
            : ($record->order_id ? DB::table('sales_orders')->where('merchant_id', $record->merchant_id)->where('id', $record->order_id)->first() : null);
        $lines = ! $details ? [] : ($order ? DB::table('sales_order_lines')->where('order_id', $order->id)->orderBy('id')->get()->all() : json_decode($record->lines, flags: JSON_THROW_ON_ERROR));

        $tableName = $details ? ($record->table_id ? DB::table('dining_tables')->where('merchant_id', $record->merchant_id)->where('id', $record->table_id)->value('name') : null) : $record->request_table_name;

        return ['id' => $record->id, 'customer_name' => $record->customer_name, 'table_name' => $tableName, 'notes' => $record->notes, 'status' => $record->status,
            'rejection_reason' => $record->rejection_reason, 'order_id' => $record->order_id,
            'order_status' => $order?->status, 'payment_status' => $order?->payment_status ?? 'pending',
            'total_minor' => (int) ($order?->total_minor ?? $record->total_minor), 'original_total_minor' => (int) $record->total_minor,
            'tax_minor' => (int) ($order->tax_minor ?? 0), 'tax_rate_bps' => (int) ($order->tax_rate_bps ?? 0),
            'qris' => $details && $order ? app(QrisPayments::class)->summary($order->id) : null,
            'bill_url' => $details && ($order->paid_at ?? null) ? '/customer-bill/'.self::trackingToken($record) : null,
            'created_at' => $record->created_at, 'lines' => array_map(fn (object $line) => ['product_name' => $line->product_name, 'variant_name' => $line->variant_name,
                'packaging_name' => $line->packaging_name ?? null, 'packaging_is_asset' => (bool) ($line->packaging_is_asset ?? false), 'quantity' => (int) $line->quantity, 'total_minor' => (int) $line->total_minor,
                'addons' => array_map(fn (array $option) => ['name' => $option['name']], json_decode($line->addons, true, flags: JSON_THROW_ON_ERROR))], $lines),
            ...($includeToken ? ['tracking_url' => url('/order-status/'.self::trackingToken($record))] : [])];
    }
}
