<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesReports
{
    public function __construct(private CashAccess $access) {}

    public function dashboard(Request $request, int $merchant)
    {
        $active = $this->access->merchant($request, $merchant);
        $today = CarbonImmutable::now($active->timezone)->startOfDay();
        $report = DB::transaction(fn () => $this->build($merchant, $today->subDays(6), $today));

        $activeProductStock = DB::table('product_stock_items as s')->join('products as p', 'p.id', '=', 's.product_id')->leftJoin('product_variants as v', 'v.id', '=', 's.variant_key')
            ->where('s.merchant_id', $merchant)->whereNull('p.deleted_at')->where('p.is_active', true)->where('p.type', '!=', 'recipe')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('p.has_variants', false)->where('s.variant_key', 0))->orWhere(fn ($q) => $q->where('p.has_variants', true)->where('v.is_active', true)))->select('s.inventory_item_id');
        $inventory = DB::table('inventory_items')->where('merchant_id', $merchant)->whereNull('archived_at')->where('is_asset', false)
            ->where(fn ($q) => $q->where('kind', '!=', 'products')->orWhereIn('id', $activeProductStock));

        return response()->json([
            ...$report, 'today' => $report['daily'][6],
            'active_shifts' => DB::table('cashier_shifts')->where('merchant_id', $merchant)->whereNull('closed_at')->count(),
            'empty_stock_count' => (clone $inventory)->where('stock_units', '<=', 0)->count(),
            'low_stock_count' => (clone $inventory)->where('stock_units', '>', 0)->whereColumn('stock_units', '<=', 'minimum_stock_units')->count(),
            'stock_alerts' => (clone $inventory)->where(fn ($q) => $q->where('stock_units', '<=', 0)->orWhereColumn('stock_units', '<=', 'minimum_stock_units'))->orderBy('stock_units')->orderBy('id')->limit(10)->get(['id', 'name', 'kind', 'unit', 'stock_units', 'minimum_stock_units']),
            'empty_stock' => (clone $inventory)->where('stock_units', '<=', 0)->orderBy('name')->limit(5)->get(['id', 'name', 'unit', 'kind']),
            'recent_orders' => DB::table('sales_orders')->where('merchant_id', $merchant)->orderByDesc('id')->limit(5)->get(['id', 'customer_name', 'table_name', 'total_minor', 'status', 'payment_status']),
        ]);
    }

    public function index(Request $request, int $merchant)
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate(['start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d'], 'format' => ['nullable', 'in:csv']]);
        $today = CarbonImmutable::now($active->timezone)->startOfDay();
        $advanced = app(TenantEntitlements::class)->feature($active->tenant_id, 'advanced_reports');
        $start = isset($data['start']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['start'], $active->timezone) : ($advanced ? $today->startOfMonth() : $today->subDays(6));
        $end = isset($data['end']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['end'], $active->timezone) : $today;
        if ($end->lessThan($start) || $start->diffInDays($end) > 91) {
            throw ValidationException::withMessages(['end' => 'Pilih rentang berurutan maksimal 92 hari.']);
        }
        abort_if(! $advanced && (($data['format'] ?? null) === 'csv' || $start->diffInDays($end) > 6), 403, 'Laporan lebih dari 7 hari dan ekspor CSV memerlukan paket Growth atau Pro.');
        $report = DB::transaction(fn () => $this->build($merchant, $start, $end));
        if (($data['format'] ?? null) !== 'csv') {
            return response()->json($report)->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($report): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Tanggal', 'Pembayaran', 'Subtotal', 'Potongan', 'Penjualan sebelum pajak', 'Modal', 'Refund sebelum pajak', 'Penjualan bersih', 'Pajak penjualan', 'Pembayaran diterima', 'Kasflow masuk', 'Kasflow keluar'], ',', '"', '');
            foreach ($report['daily'] as $day) {
                fputcsv($file, [$day['date'], $day['paid_count'], ...array_map(fn (string $field) => number_format($day[$field] / 100, 2, '.', ''),
                    ['subtotal_minor', 'discount_minor', 'sales_before_tax_minor', 'cost_minor', 'refund_before_tax_minor', 'net_sales_minor', 'net_tax_minor', 'collected_minor', 'income_minor', 'expense_minor'])], ',', '"', '');
            }
            fclose($file);
        }, 'laporan-'.$start->toDateString().'-'.$end->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function taxes(Request $request, int $merchant)
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate(['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start'], $active->timezone);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['end'], $active->timezone);
        abort_if($end->lessThan($start) || $start->diffInDays($end) > 91, 422, 'Pilih rentang berurutan maksimal 92 hari.');
        abort_if(! app(TenantEntitlements::class)->feature($active->tenant_id, 'advanced_reports') && $start->diffInDays($end) > 6, 403, 'Laporan lebih dari 7 hari memerlukan paket Growth atau Pro.');
        $base = DB::table('sales_orders')->where('merchant_id', $merchant);
        $paid = (clone $base)->whereNotNull('paid_at')->where('paid_at', '>=', $start->utc())->where('paid_at', '<', $end->addDay()->utc())
            ->selectRaw("id as order_id, paid_at as occurred_at, 'paid' as event, total_minor - tax_minor as basis_minor, tax_rate_bps, tax_minor");
        $refund = (clone $base)->where('payment_status', 'refunded')->where('reversed_at', '>=', $start->utc())->where('reversed_at', '<', $end->addDay()->utc())
            ->selectRaw("id as order_id, reversed_at as occurred_at, 'refunded' as event, -(COALESCE((SELECT SUM(amount_minor) FROM order_payment_parts WHERE order_id = sales_orders.id AND refunded_at IS NOT NULL), total_minor) - tax_minor) as basis_minor, tax_rate_bps, -tax_minor as tax_minor");
        $query = DB::query()->fromSub($paid->unionAll($refund), 'events');

        return response()->json(['total_minor' => (int) (clone $query)->sum('tax_minor'), 'timezone' => $active->timezone,
            'records' => $query->orderByDesc('occurred_at')->orderByDesc('order_id')->orderBy('event')->paginate(10)->through(fn ($row) => [...(array) $row, 'occurred_at' => CarbonImmutable::parse($row->occurred_at, 'UTC')->setTimezone($active->timezone)->toIso8601String()])])->header('Cache-Control', 'private, no-store');
    }

    private function build(int $merchant, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $daily = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $daily[$day->toDateString()] = ['date' => $day->toDateString(), 'paid_count' => 0, 'orders_count' => 0, 'pending_count' => 0,
                'subtotal_minor' => 0, 'discount_minor' => 0, 'sales_minor' => 0, 'refund_minor' => 0, 'net_sales_minor' => 0,
                'sales_before_tax_minor' => 0, 'refund_before_tax_minor' => 0, 'net_tax_minor' => 0, 'cost_minor' => 0, 'unknown_cost_count' => 0, 'tax_minor' => 0, 'tax_refund_minor' => 0, 'collected_minor' => 0, 'income_minor' => 0, 'expense_minor' => 0, 'net_cashflow_minor' => 0];
        }
        $methods = array_fill_keys([...CashLedger::METHODS, 'mixed'], ['sales_minor' => 0, 'refund_minor' => 0, 'income_minor' => 0, 'expense_minor' => 0]);
        $paid = $this->bucket(DB::table('sales_orders')->where('merchant_id', $merchant)->whereNotNull('paid_at'), 'paid_at', $start, $end)
            ->selectRaw('method, COUNT(*) as paid_count, SUM(COALESCE(subtotal_minor, total_minor)) as subtotal_minor, SUM(discount_minor) as discount_minor, SUM(total_minor) as sales_minor, SUM(tax_minor) as tax_minor, SUM(total_minor) as collected_minor')
            ->groupBy('local_date', 'method')->get();
        foreach ($paid as $row) {
            foreach (['paid_count', 'subtotal_minor', 'discount_minor', 'sales_minor', 'tax_minor'] as $field) {
                $daily[$row->local_date][$field] += (int) $row->$field;
            }
            $methods[$row->method]['sales_minor'] += (int) $row->sales_minor;
        }
        $mixedParts = $this->bucket(DB::table('order_payment_parts as p')->join('sales_orders as o', 'o.id', '=', 'p.order_id')->where('o.merchant_id', $merchant)->where('o.method', 'mixed')->whereNotNull('o.paid_at'), 'o.paid_at', $start, $end)->selectRaw('p.method, SUM(p.amount_minor) as amount')->groupBy('local_date', 'p.method')->get();
        foreach ($mixedParts as $part) {
            $methods[$part->method]['sales_minor'] += (int) $part->amount;
            $methods['mixed']['sales_minor'] -= (int) $part->amount;
        }
        $refunds = $this->bucket(DB::table('sales_orders')->where('merchant_id', $merchant)->where('payment_status', 'refunded'), 'reversed_at', $start, $end)
            ->selectRaw('method, SUM(COALESCE((SELECT SUM(amount_minor) FROM order_payment_parts WHERE order_id = sales_orders.id AND refunded_at IS NOT NULL), total_minor)) as refund_minor, SUM(tax_minor) as tax_refund_minor')->groupBy('local_date', 'method')->get();
        foreach ($refunds as $row) {
            $daily[$row->local_date]['refund_minor'] += (int) $row->refund_minor;
            $daily[$row->local_date]['tax_refund_minor'] += (int) $row->tax_refund_minor;
            $methods[$row->method]['refund_minor'] += (int) $row->refund_minor;
        }
        $mixedRefunds = $this->bucket(DB::table('order_payment_parts as p')->join('sales_orders as o', 'o.id', '=', 'p.order_id')->where('o.merchant_id', $merchant)->where('o.method', 'mixed')->whereNotNull('p.refunded_at'), 'p.refunded_at', $start, $end)->selectRaw('p.method, SUM(p.amount_minor) as amount')->groupBy('local_date', 'p.method')->get();
        foreach ($mixedRefunds as $part) {
            $methods[$part->method]['refund_minor'] += (int) $part->amount;
            $methods['mixed']['refund_minor'] -= (int) $part->amount;
        }
        $entries = $this->bucket(DB::table('cashflow_entries')->where('merchant_id', $merchant)->whereNull('voided_at'), 'occurred_at', $start, $end)
            ->selectRaw('method, direction, source, SUM(amount_minor) as amount')->groupBy('local_date', 'method', 'direction', 'source')->get();
        foreach ($entries as $row) {
            $field = $row->direction === 'in' ? 'income_minor' : 'expense_minor';
            if ($row->source === 'sale' && $row->direction === 'in') {
                $daily[$row->local_date]['collected_minor'] += (int) $row->amount;
            }
            $daily[$row->local_date][$field] += (int) $row->amount;
            $methods[$row->method][$field] += (int) $row->amount;
        }
        // Costs come only from the immutable line snapshot; unknown historical costs stay explicit.
        $returnedCosts = app(ReturnedCosts::class)->orders($merchant);
        foreach (['paid_at' => 1, 'reversed_at' => -1] as $date => $sign) {
            $costs = DB::table('sales_order_lines as l')->join('sales_orders as o', 'o.id', '=', 'l.order_id')->where('o.merchant_id', $merchant)->whereNotNull('o.paid_at');
            if ($sign < 0) {
                $costs->where('o.payment_status', 'refunded')->whereIn('o.id', $returnedCosts);
            }
            $costs = $this->bucket($costs, 'o.'.$date, $start, $end)->selectRaw('SUM(CASE WHEN l.cost_snapshot IS NOT NULL AND l.unit_cost_minor IS NOT NULL THEN COALESCE(l.total_cost_minor,l.unit_cost_minor * l.quantity) ELSE 0 END) as cost_minor, COUNT(DISTINCT CASE WHEN l.cost_snapshot IS NULL OR l.unit_cost_minor IS NULL THEN o.id END) as unknown_cost_count')->groupBy('local_date')->get();
            foreach ($costs as $cost) {
                $daily[$cost->local_date]['cost_minor'] += $sign * (int) $cost->cost_minor;
                if ($sign > 0) {
                    $daily[$cost->local_date]['unknown_cost_count'] += (int) $cost->unknown_cost_count;
                }
            }
        }
        $orders = $this->bucket(DB::table('sales_orders')->where('merchant_id', $merchant), 'created_at', $start, $end)
            ->selectRaw("COUNT(*) as orders_count, SUM(CASE WHEN payment_status = 'pending' AND status <> 'cancelled' THEN 1 ELSE 0 END) as pending_count")
            ->groupBy('local_date')->get();
        foreach ($orders as $row) {
            $daily[$row->local_date]['orders_count'] = (int) $row->orders_count;
            $daily[$row->local_date]['pending_count'] = (int) $row->pending_count;
        }
        $totals = array_fill_keys(array_diff(array_keys(reset($daily)), ['date']), 0);
        foreach ($daily as &$day) {
            $day['sales_before_tax_minor'] = $day['sales_minor'] - $day['tax_minor'];
            $day['refund_before_tax_minor'] = $day['refund_minor'] - $day['tax_refund_minor'];
            $day['net_tax_minor'] = $day['tax_minor'] - $day['tax_refund_minor'];
            $day['net_sales_minor'] = $day['sales_before_tax_minor'] - $day['cost_minor'] - $day['refund_before_tax_minor'];
            $day['net_cashflow_minor'] = $day['income_minor'] - $day['expense_minor'];
            foreach ($totals as $field => $_) {
                $totals[$field] += $day[$field];
            }
        }
        unset($day);

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'timezone' => $start->timezoneName,
            'totals' => $totals, 'methods' => $methods, 'daily' => array_values($daily)];
    }

    private function bucket(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        // UTC bounds for each local day keep this portable without database timezone tables.
        $case = 'CASE';
        $bindings = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $case .= " WHEN $column >= ? AND $column < ? THEN ?";
            array_push($bindings, $day->utc()->format('Y-m-d H:i:s'), $day->addDay()->utc()->format('Y-m-d H:i:s'), $day->toDateString());
        }

        return $query->where($column, '>=', $start->utc())->where($column, '<', $end->addDay()->utc())->selectRaw($case.' END as local_date', $bindings);
    }
}
