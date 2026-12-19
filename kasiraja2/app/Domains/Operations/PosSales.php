<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PosSales
{
    public function __construct(
        private CashAccess $access,
        private SaleCatalog $catalog,
        private SalePricing $pricing,
        private SaleStock $stock,
        private CashLedger $ledger,
        private TenantEntitlements $entitlements,
        private SalePromotions $promotions,
    ) {}

    public function catalog(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'], 'category_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $this->catalog->available($active->tenant_id, $merchant);
        if (! empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(fn (Builder $q) => $q->where('products.name', 'like', $term)
                ->orWhere('products.sku', 'like', $term)->orWhere('products.barcode', 'like', $term));
        }
        $this->catalog->filter($query, $active->tenant_id, $data);
        $products = $query->orderBy('products.name')->orderBy('products.id')->paginate(PageSize::get('per_page', [10, 12, 24, 25, 36, 48, 50, 100], 12));
        $configuration = $this->catalog->configuration($active->tenant_id, $products->pluck('id')->all());
        $packaging = app(PackagingOptions::class)->forProducts($merchant, $products->pluck('id')->all());
        $variantPacking = app(PackagingOptions::class)->forVariants($merchant, $configuration['variants']->flatten(1)->pluck('id')->all());
        $products->through(function (object $product) use ($merchant, $configuration, $packaging, $variantPacking) {
            $card = $this->catalog->card($product, $merchant, $configuration);
            $card['packaging'] = $packaging[$product->id] ?? [];
            foreach ($card['variants'] as &$variant) {
                if (array_key_exists($variant['id'], $variantPacking)) {
                    $variant['packaging'] = $variantPacking[$variant['id']];
                }
            }

            return $this->catalog->presentCard($card, $merchant);
        });

        return response()->json([
            'products' => $products,
            'categories' => $this->catalog->categories($active->tenant_id),
            'current_shift' => DB::table('cashier_shifts')->where('merchant_id', $merchant)
                ->where('active_user_id', $request->user()->id)->first(['id', 'name']),
            'tax' => app(SaleTax::class)->calculate($merchant, 0),
            'can_checkout' => $this->entitlements->catalogWritable($active->tenant_id),
        ]);
    }

    public function lookups(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $term = '%'.($data['search'] ?? '').'%';

        return response()->json([
            'loyalty_enabled' => app(Loyalty::class)->rule($merchant)['enabled'],
            'branch' => ['name' => $active->name, 'logo_url' => ($logo = DB::table('merchants')->where('id', $merchant)->value('logo_key')) ? '/branch-logo/'.$merchant.'/'.$logo : null],
            'customers' => DB::table('customers')->whereNull('deleted_at')->where('merchant_id', $merchant)->whereNull('archived_at')
                ->where(fn (Builder $q) => $q->where('name', 'like', $term)->orWhere('phone', 'like', $term))
                ->orderBy('name')->orderBy('id')->limit(100)->get(['id', 'name', 'phone']),
            'tables' => DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')
                ->where('name', 'like', $term)->orderBy('name')->orderBy('id')->limit(100)->get(['id', 'name']),
            'discounts' => $this->promotions->active($merchant)->where('kind', 'discounts')->where('rules_version', 1)->where('name', 'like', $term)
                ->orderBy('name')->limit(100)->get(['id', 'name']),
        ]);
    }

    public function checkout(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:product_id,variant_id,quantity,addon_ids,packaging_id'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.packaging_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            'items.*.addon_ids' => ['present', 'array', 'list', 'max:100'],
            'items.*.addon_ids.*' => ['integer', 'min:1'],
            'method' => ['required', Rule::in(CashLedger::METHODS)],
            'paid' => ['required', 'boolean'],
            'expected_gift_signature' => ['nullable', 'string', 'size:64'],
            'expected_total_minor' => ['required', 'integer', 'min:0', 'max:'.CashAmounts::MAX_MINOR],
            'received_amount' => ['nullable', CashAmounts::RULE],
            'notes' => ['nullable', 'string', 'max:2000'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'fulfillment' => ['sometimes', 'in:dine_in,takeaway'], 'table_id' => ['nullable', 'integer', 'min:1'],
            'discount_id' => ['nullable', 'integer', 'min:1'],
            'promotion_mode' => ['sometimes', 'in:auto,voucher,none'], 'voucher_code' => ['nullable', 'string', 'max:50'], 'reward_voucher_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $data['items'] = array_map(function (array $item): array {
            $addons = array_map('intval', $item['addon_ids']);
            if (count($addons) !== count(array_unique($addons))) {
                throw ValidationException::withMessages(['items' => 'Pilihan add-on dalam satu item tidak boleh berulang.']);
            }
            sort($addons);

            return ['product_id' => (int) $item['product_id'], 'variant_id' => isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                'quantity' => (int) $item['quantity'], 'addon_ids' => $addons, 'packaging_id' => isset($item['packaging_id']) ? (int) $item['packaging_id'] : null];
        }, $data['items']);
        $hash = $this->fingerprint($request, $data);

        return DB::transaction(function () use ($request, $merchant, $active, $data, $hash): JsonResponse {
            DB::table('tenants')->where('id', $active->tenant_id)->lockForUpdate()->firstOrFail();
            $this->access->lock($request, $merchant);
            $existing = $this->orders($merchant)->where('request_id', $data['request_id'])->first();
            if ($existing !== null) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci checkout sudah digunakan.');

                return response()->json($this->resource($existing));
            }
            abort_unless($this->entitlements->catalogWritable($active->tenant_id), 403, 'Langganan belum aktif untuk checkout.');
            $shift = $this->activeShift($request, $merchant);
            $customer = $this->party('customers', $merchant, $data['customer_id'] ?? null);
            $table = $this->party('dining_tables', $merchant, $data['table_id'] ?? null);
            $sale = $this->pricing->prepare($active->tenant_id, $merchant, $data['items'], fulfillment: $data['fulfillment'] ?? (! empty($data['table_id']) ? 'dine_in' : 'takeaway'));
            $promotion = $this->promotions->forSale($merchant, $sale, $data, $data['fulfillment'] ?? (! empty($data['table_id']) ? 'dine_in' : 'takeaway'));
            $tax = app(SaleTax::class)->calculate($merchant, $promotion['total_minor']);
            $promotion['total_minor'] = $tax['total_minor'];
            if ((int) $data['expected_total_minor'] !== $promotion['total_minor'] || ($sale['gift_signature'] ?? null) !== ($data['expected_gift_signature'] ?? null)) {
                return response()->json([
                    'code' => 'sale_price_changed',
                    'message' => 'Harga diperbarui. Periksa total terbaru dan konfirmasi kembali.',
                    ...$tax, 'total_minor' => $promotion['total_minor'], 'lines' => $sale['lines'],
                    'discount_minor' => $promotion['discount_minor'], 'promotion' => $promotion['snapshot'],
                ], 409);
            }
            $id = DB::table('sales_orders')->insertGetId([
                'merchant_id' => $merchant, 'user_id' => $request->user()->id, 'cashier_name' => $request->user()->name,
                'opened_shift_id' => $shift->id, 'customer_id' => $customer?->id, 'customer_name' => $customer?->name,
                'table_id' => $table?->id, 'table_name' => $table?->name, 'fulfillment' => $data['fulfillment'] ?? ($table ? 'dine_in' : 'takeaway'),
                ...$tax, 'bill_snapshot' => json_encode(app(SaleBill::class)->snapshot($merchant), JSON_THROW_ON_ERROR),
                'method' => $data['method'], 'total_minor' => $promotion['total_minor'], 'subtotal_minor' => $sale['total'],
                'discount_minor' => $promotion['discount_minor'], 'promotion_id' => $promotion['id'],
                'promotion_snapshot' => $promotion['snapshot'] === null ? null : json_encode($promotion['snapshot'], JSON_THROW_ON_ERROR),
                'loyalty_rule' => json_encode(app(Loyalty::class)->rule($merchant), JSON_THROW_ON_ERROR), 'customer_phone' => $customer?->phone, 'reward_voucher_id' => $data['reward_voucher_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'stock_snapshot' => json_encode($sale['stock'], JSON_THROW_ON_ERROR),
                'request_id' => $data['request_id'], 'request_hash' => $hash, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            app(SalePromotions::class)->stamp($sale['lines'], $promotion);
            foreach ($sale['lines'] as $line) {
                DB::table('sales_order_lines')->insert(['order_id' => $id, ...$line]);
            }
            $this->stock->apply($merchant, $request->user()->id, $id, $sale['stock']);
            app(SalePromotions::class)->record($id, $promotion);
            if (! empty($data['reward_voucher_id'])) {
                app(Loyalty::class)->reserve($merchant, $data['reward_voucher_id'], $id);
            }
            if ($data['paid']) {
                $order = $this->orders($merchant)->where('id', $id)->firstOrFail();
                $this->settle($request, $order, $shift->id, $data, $hash);
            }

            return response()->json($this->resource($this->orders($merchant)->where('id', $id)->firstOrFail()), 201);
        }, attempts: 3);
    }

    public function quote(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'fulfillment' => ['sometimes', 'in:dine_in,takeaway'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:product_id,variant_id,quantity,addon_ids,packaging_id'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.packaging_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            'items.*.addon_ids' => ['present', 'array', 'list', 'max:100'],
            'items.*.addon_ids.*' => ['integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'], 'discount_id' => ['nullable', 'integer', 'min:1'], 'promotion_mode' => ['sometimes', 'in:auto,voucher,none'], 'voucher_code' => ['nullable', 'string', 'max:50'], 'reward_voucher_id' => ['nullable', 'integer', 'min:1'],
        ]);
        foreach ($data['items'] as &$item) {
            $item['addon_ids'] = array_map('intval', $item['addon_ids']);
        }
        unset($item);

        return DB::transaction(function () use ($request, $merchant, $active, $data): JsonResponse {
            DB::table('tenants')->where('id', $active->tenant_id)->lockForUpdate()->firstOrFail();
            $this->access->lock($request, $merchant);
            $sale = $this->pricing->prepare($active->tenant_id, $merchant, $data['items'], fulfillment: $data['fulfillment'] ?? (! empty($data['table_id']) ? 'dine_in' : 'takeaway'));
            $promotion = $this->promotions->forSale($merchant, $sale, $data, $data['fulfillment'] ?? (! empty($data['table_id']) ? 'dine_in' : 'takeaway'));
            $tax = app(SaleTax::class)->calculate($merchant, $promotion['total_minor']);
            $promotion['total_minor'] = $tax['total_minor'];

            return response()->json([...$tax, 'gift_signature' => $sale['gift_signature'] ?? null, 'subtotal_minor' => $sale['total'], 'total_minor' => $promotion['total_minor'],
                'available_promotions' => $this->promotions->offers($merchant, $sale['lines']), 'discount_minor' => $promotion['discount_minor'], 'promotion' => $promotion['snapshot'], 'applied_promotions' => $promotion['applied_promotions'] ?? [], 'lines' => $sale['lines']]);
        }, attempts: 3);
    }

    public function index(Request $request, int $merchant): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:150']]);
        $query = $this->orders($merchant);
        if (! empty($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->where(fn (Builder $q) => $q->where('id', $data['search'])->orWhere('customer_name', 'like', $term)->orWhere('table_name', 'like', $term));
        }
        $orders = $query->orderByDesc('id')->paginate(PageSize::get());
        $orders->through(fn (object $order) => $this->resource($order, false));

        return response()->json([
            'orders' => $orders,
            'legacy_pending' => DB::table('customer_order_requests')->where('merchant_id', $merchant)->where('status', 'pending')->count(),
            'can_refund' => ($this->access->allows($request, $merchant, 'orders.refund') || $this->access->allows($request, $merchant, 'merchant.settings.manage')),
        ]);
    }

    public function show(Request $request, int $merchant, int $order): JsonResponse
    {
        $this->access->merchant($request, $merchant);

        return response()->json($this->resource($this->orders($merchant)->where('id', $order)->firstOrFail()));
    }

    public function pay(Request $request, int $merchant, int $order): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'method' => ['required', Rule::in(CashLedger::METHODS)],
            'received_amount' => ['nullable', CashAmounts::RULE],
        ]);
        $hash = $this->fingerprint($request, $data);

        return DB::transaction(function () use ($request, $merchant, $order, $data, $hash): JsonResponse {
            $this->access->lock($request, $merchant);
            $record = $this->orders($merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            if ($record->payment_status !== 'pending') {
                abort_unless($record->payment_request_id === $data['request_id'] && $record->payment_hash === $hash, 409, 'Pembayaran sudah diproses.');

                return response()->json($this->resource($record));
            }
            abort_if($record->status === 'cancelled', 409, 'Pesanan sudah dibatalkan.');
            $parts = DB::table('order_payment_parts')->where('order_id', $order)->get();
            if ($parts->count()) {
                abort_unless($parts->count() === 1, 409, 'Gunakan pembayaran per bagian tagihan.');

                return app(SplitPayments::class)->pay($request, $merchant, $order, $parts->first()->id);
            }
            $shift = $this->activeShift($request, $merchant);
            $this->settle($request, $record, $shift->id, $data, $hash);

            return response()->json($this->resource($this->orders($merchant)->where('id', $order)->firstOrFail()));
        }, attempts: 3);
    }

    public function status(Request $request, int $merchant, int $order): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate(['status' => ['required', Rule::in(['preparing', 'ready', 'completed'])]]);

        return DB::transaction(function () use ($request, $merchant, $order, $data): JsonResponse {
            $this->access->lock($request, $merchant);
            $record = $this->orders($merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            abort_if($record->payment_status !== 'paid', 409, 'Semua bagian pembayaran harus lunas sebelum pesanan diproses.');
            $next = ['queued' => 'preparing', 'preparing' => 'ready', 'ready' => 'completed'];
            abort_unless($record->status === $data['status'] || ($next[$record->status] ?? null) === $data['status'], 409, 'Urutan status pesanan tidak sesuai.');
            abort_if($data['status'] === 'completed' && $record->payment_status !== 'paid', 409, 'Selesaikan pembayaran sebelum menutup pesanan.');
            if ($data['status'] === 'ready') {
                DB::table('sales_order_lines')->where('order_id', $order)->update(['ready_quantity' => DB::raw('quantity'), 'kitchen_version' => DB::raw('kitchen_version + 1')]);
            }
            $this->orders($merchant)->where('id', $order)->update(['status' => $data['status'], 'updated_at' => now('UTC')]);
            app(SplitPayments::class)->event($order, $data['status'], null, $request->user()->id);

            return response()->json($this->resource($this->orders($merchant)->where('id', $order)->firstOrFail()));
        }, attempts: 3);
    }

    public function reverse(Request $request, int $merchant, int $order): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        if (DB::table('order_payment_parts')->where('order_id', $order)->exists()) {
            return app(SplitPayments::class)->refund($request, $merchant, $order);
        }
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $hash = $this->fingerprint($request, $data);

        return DB::transaction(function () use ($request, $merchant, $order, $data, $hash): JsonResponse {
            $this->access->lock($request, $merchant);
            $record = $this->orders($merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            if ($record->reversed_at !== null) {
                abort_unless($record->reversal_request_id === $data['request_id'] && $record->reversal_hash === $hash, 409, 'Pesanan sudah dibatalkan atau dikembalikan.');

                return response()->json($this->resource($record));
            }
            if ($record->payment_status === 'paid') {
                abort_unless(($this->access->allows($request, $merchant, 'orders.refund') || $this->access->allows($request, $merchant, 'merchant.settings.manage')), 403);
                $shift = $this->activeShift($request, $merchant);
                $this->paymentEntry($request, $record, $shift->id, 'out', 'refund');
                $this->ledger->checkBalance($shift->id);
            }
            app(Loyalty::class)->reverse($record, $request->user()->id);
            $this->stock->apply($merchant, $request->user()->id, $order,
                json_decode($record->stock_snapshot, true, flags: JSON_THROW_ON_ERROR), true);
            $this->orders($merchant)->where('id', $order)->update([
                'status' => 'cancelled', 'payment_status' => $record->payment_status === 'paid' ? 'refunded' : 'pending',
                'reversal_request_id' => $data['request_id'], 'reversal_hash' => $hash,
                'reversal_reason' => $data['reason'], 'reversed_by_name' => $request->user()->name,
                'reversed_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);

            return response()->json($this->resource($this->orders($merchant)->where('id', $order)->firstOrFail()));
        }, attempts: 3);
    }

    private function settle(Request $request, object $order, int $shift, array $data, string $hash): void
    {
        app(Loyalty::class)->paid($order, $request->user()->id);
        $received = (int) $order->total_minor;
        if ($data['method'] === 'cash' && $order->total_minor > 0) {
            if (! isset($data['received_amount']) || CashAmounts::minor($data['received_amount']) < $order->total_minor) {
                throw ValidationException::withMessages(['received_amount' => 'Uang diterima harus mencukupi total pesanan.']);
            }
            $received = CashAmounts::minor($data['received_amount']);
        }
        $order->method = $data['method'];
        $this->paymentEntry($request, $order, $shift, 'in', 'sale');
        $this->ledger->checkBalance($shift);
        $bill = $order->bill_snapshot ? json_decode($order->bill_snapshot, true, flags: JSON_THROW_ON_ERROR) : null;
        if ($bill) {
            $bill['points_earned'] = (int) DB::table('loyalty_entries')->where('event_key', 'earn:'.$order->id)->value('delta');
            $bill['points_balance'] = $order->customer_id ? (int) DB::table('loyalty_accounts')->where('merchant_id', $order->merchant_id)->where('customer_id', $order->customer_id)->value('balance') : null;
        }
        $this->orders($order->merchant_id)->where('id', $order->id)->update([
            'bill_snapshot' => $bill ? json_encode($bill, JSON_THROW_ON_ERROR) : null,
            'method' => $data['method'], 'payment_status' => 'paid', 'paid_shift_id' => $shift,
            'received_minor' => $received, 'paid_at' => now('UTC'), 'updated_at' => now('UTC'),
            'payment_request_id' => $data['request_id'], 'payment_hash' => $hash,
        ]);
    }

    private function paymentEntry(Request $request, object $order, int $shift, string $direction, string $source): void
    {
        if ((int) $order->total_minor === 0) {
            return;
        }
        DB::table('cashflow_entries')->insert([
            'merchant_id' => $order->merchant_id, 'shift_id' => $shift, 'user_id' => $request->user()->id,
            'user_name' => $request->user()->name, 'order_id' => $order->id, 'source' => $source, 'event_key' => 'order:'.$order->id.':'.$source,
            'title' => ($direction === 'in' ? 'Penjualan POS #' : 'Pengembalian POS #').$order->id,
            'direction' => $direction, 'method' => $order->method, 'category' => 'other',
            'amount_minor' => $order->total_minor, 'occurred_at' => now('UTC'), 'created_at' => now('UTC'),
            'request_id' => bin2hex(random_bytes(16)), 'request_hash' => hash('sha256', $source.':'.$order->id),
        ]);
    }

    private function activeShift(Request $request, int $merchant): object
    {
        $shift = DB::table('cashier_shifts')->where('merchant_id', $merchant)->where('active_user_id', $request->user()->id)->first();
        abort_if($shift === null, 409, 'Buka shift kasir terlebih dahulu.');

        return $shift;
    }

    private function party(string $table, int $merchant, ?int $id): ?object
    {
        return $id === null ? null : DB::table($table)->when($table === 'customers', fn ($q) => $q->whereNull('deleted_at'))->where('merchant_id', $merchant)->where('id', $id)->whereNull('archived_at')->firstOrFail();
    }

    private function orders(int $merchant): Builder
    {
        return DB::table('sales_orders')->where('merchant_id', $merchant);
    }

    private function fingerprint(Request $request, array $data): string
    {
        unset($data['request_id']);

        return hash('sha256', json_encode(['actor' => $request->user()->id, ...$data], JSON_THROW_ON_ERROR));
    }

    private function resource(object $order, bool $lines = true): array
    {
        $result = [
            'customer_id' => $order->customer_id, 'customer_phone' => $order->customer_phone, 'reward_voucher_id' => $order->reward_voucher_id,
            'loyalty_enabled' => $lines ? app(Loyalty::class)->rule($order->merchant_id)['enabled'] : null,
            'points_earned' => $lines ? (int) DB::table('loyalty_entries')->where('event_key', 'earn:'.$order->id)->value('delta') : null,
            'points_balance' => $lines && $order->customer_id ? (int) DB::table('loyalty_accounts')->where('merchant_id', $order->merchant_id)->where('customer_id', $order->customer_id)->value('balance') : null,
            'notification_cursor' => (int) DB::table('order_status_events')->where('order_id', $order->id)->max('id'), 'id' => $order->id, 'cashier_name' => $order->cashier_name, 'customer_name' => $order->customer_name,
            'table_name' => $order->table_name, 'method' => $order->method, 'status' => $order->status,
            'tax_minor' => (int) $order->tax_minor, 'tax_rate_bps' => (int) $order->tax_rate_bps,
            'bill_url' => $order->paid_at ? '/bills/'.$order->merchant_id.'/'.$order->id : null,
            'payment_status' => $order->payment_status, 'total_minor' => (int) $order->total_minor,
            'subtotal_minor' => (int) ($order->subtotal_minor ?? $order->total_minor), 'discount_minor' => (int) $order->discount_minor,
            'promotion' => $order->promotion_snapshot === null ? null : json_decode($order->promotion_snapshot, true, flags: JSON_THROW_ON_ERROR),
            'received_minor' => $order->received_minor === null ? null : (int) $order->received_minor,
            'change_minor' => $order->method === 'cash' && $order->received_minor !== null ? (int) $order->received_minor - (int) $order->total_minor : 0,
            'created_at' => $order->created_at, 'paid_at' => $order->paid_at,
            'notes' => $order->notes, 'reversal_reason' => $order->reversal_reason,
            'reversed_at' => $order->reversed_at, 'reversed_by_name' => $order->reversed_by_name,
        ];
        if ($lines) {
            $split = app(SplitPayments::class)->view($order);
            $result['parts'] = $split['parts'];
            $result['gateway_paid'] = $split['gateway_paid'];
            $result['gateway_refund_status'] = $split['gateway_refund_status'];
            $result['gateway_enabled'] = $split['gateway_enabled'];
            $result['origin'] = $order->origin;
            $result['split_mode'] = $order->split_mode;
            $result['qris'] = app(QrisPayments::class)->summary($order->id);
            $result['lines'] = DB::table('sales_order_lines')->where('order_id', $order->id)->orderBy('id')->get()
                ->map(fn (object $line) => [
                    'gallery_url' => '/api/v1/orders/'.$order->merchant_id.'/'.$order->id.'/gallery/'.$line->product_id, 'id' => $line->id, 'ready_quantity' => in_array($order->status, ['ready', 'completed']) ? (int) $line->quantity : (int) $line->ready_quantity, 'is_gift' => (bool) $line->is_gift, 'discount_minor' => (int) $line->discount_minor, 'product_name' => $line->product_name, 'sku' => $line->sku, 'variant_name' => $line->variant_name,
                    'packaging_name' => $line->packaging_name, 'packaging_is_asset' => (bool) $line->packaging_is_asset,
                    'quantity' => (int) $line->quantity, 'unit_minor' => (int) $line->unit_minor,
                    'total_minor' => (int) $line->total_minor, 'addons' => json_decode($line->addons, true, flags: JSON_THROW_ON_ERROR),
                ]);
        }

        if (isset($result['lines'])) {
            $result['preparation'] = app(SplitPayments::class)->readiness($result['lines']);
        }

        return $result;
    }
}
