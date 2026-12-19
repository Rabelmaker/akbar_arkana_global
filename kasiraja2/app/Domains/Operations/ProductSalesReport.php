<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\ProductPhotos;
use App\Domains\Subscription\TenantEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductSalesReport
{
    public function index(Request $r, int $merchant)
    {
        $shop = app(CashAccess::class)->merchant($r, $merchant, 'reports.view');
        $d = $r->validate(['start' => 'nullable|date_format:Y-m-d', 'end' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:150', 'variants' => 'sometimes|boolean', 'sort' => 'sometimes|in:quantity,orders,revenue,profit', 'format' => 'sometimes|in:csv']);
        $end = isset($d['end']) ? CarbonImmutable::parse($d['end'], $shop->timezone)->endOfDay() : CarbonImmutable::now($shop->timezone)->endOfDay();
        $start = isset($d['start']) ? CarbonImmutable::parse($d['start'], $shop->timezone)->startOfDay() : $end->startOfDay()->subDays(6);
        abort_if($end->lt($start) || $start->diffInDays($end) > 92, 422, 'Pilih periode maksimal 92 hari.');
        $advanced = app(TenantEntitlements::class)->feature($shop->tenant_id, 'advanced_reports');
        abort_if(! $advanced && (($d['format'] ?? '') === 'csv' || $start->diffInDays($end) > 7), 403, 'Periode panjang dan ekspor memerlukan Growth atau Pro.');
        if (($d['format'] ?? '') === 'csv') {
            app(CashAccess::class)->merchant($r, $merchant, 'reports.export');
        }
        $rows = DB::table('sales_order_lines as l')->join('sales_orders as o', 'o.id', '=', 'l.order_id')->where('o.merchant_id', $merchant)->whereNotNull('o.paid_at')->where(fn ($q) => $q->whereBetween('o.paid_at', [$start->utc(), $end->utc()])->orWhereBetween('o.reversed_at', [$start->utc(), $end->utc()]))->select('l.*', 'o.paid_at', 'o.reversed_at', 'o.payment_status', 'o.reversed_at as stock_reversed_at', 'o.discount_minor as order_discount_minor', 'o.promotion_snapshot')->get();
        foreach ($rows->groupBy('order_id') as $orderLines) {
            $first = $orderLines->first();
            if ((int) $orderLines->sum('discount_minor') !== (int) $first->order_discount_minor) {
                $snapshot = json_decode($first->promotion_snapshot ?? 'null', true);
                $copies = $orderLines->map(fn ($l) => (array) $l)->values()->all();
                $result = ['discount_minor' => (int) $first->order_discount_minor, 'snapshot' => $snapshot];
                if (isset($snapshot['applied_promotions'])) {
                    $result['applied_promotions'] = $snapshot['applied_promotions'];
                }
                app(SalePromotions::class)->stamp($copies, $result);
                foreach ($orderLines->values() as $index => $line) {
                    $line->discount_minor = $copies[$index]['discount_minor'];
                }
            }
        }
        $returned = app(ReturnedCosts::class)->orders($merchant);
        $groups = [];
        $unknown = [];
        foreach ($rows as $l) {
            if (($d['q'] ?? '') !== '' && ! str_contains(mb_strtolower($l->product_name), mb_strtolower($d['q']))) {
                continue;
            }
            $key = $l->product_id.':'.($l->variant_id ?? 0);
            $g = $groups[$key] ?? ['product_id' => $l->product_id, 'variant_id' => $l->variant_id, 'name' => $l->product_name, 'variant_name' => $l->variant_name, 'quantity' => 0, 'orders' => [], 'revenue_minor' => 0, 'cost_minor' => 0, 'verified_revenue_minor' => 0, 'unknown_orders' => []];
            $amount = max(0, $l->total_minor - $l->discount_minor);
            $known = $l->cost_snapshot !== null && $l->unit_cost_minor !== null;
            $paid = CarbonImmutable::parse($l->paid_at, 'UTC')->betweenIncluded($start, $end);
            $refund = $l->payment_status === 'refunded' && $l->reversed_at && CarbonImmutable::parse($l->reversed_at, 'UTC')->betweenIncluded($start, $end);
            if ($paid) {
                $g['quantity'] += $l->quantity;
                $g['orders'][$l->order_id] = true;
                $g['revenue_minor'] += $amount;
                if ($known) {
                    $g['cost_minor'] += ($l->total_cost_minor ?? $l->unit_cost_minor * $l->quantity);
                    $g['verified_revenue_minor'] += $amount;
                } else {
                    $g['unknown_orders'][$l->order_id] = true;
                    $unknown[$l->order_id] = true;
                }
            }
            if ($refund) {
                $g['revenue_minor'] -= $amount;
                if ($known) {
                    $g['verified_revenue_minor'] -= $amount;
                    if (in_array($l->order_id, $returned)) {
                        $g['cost_minor'] -= ($l->total_cost_minor ?? $l->unit_cost_minor * $l->quantity);
                    }
                } else {
                    $g['unknown_orders'][$l->order_id] = true;
                    $unknown[$l->order_id] = true;
                }
            }
            $groups[$key] = $g;
        }
        $result = [];
        foreach ($groups as $g) {
            $g['order_count'] = count($g['orders']);
            $g['unknown_cost_orders'] = count($g['unknown_orders']);
            unset($g['orders'],$g['unknown_orders']);
            $g['gross_profit_minor'] = $g['verified_revenue_minor'] - $g['cost_minor'];
            $g['margin_percent'] = $g['verified_revenue_minor'] > 0 ? round($g['gross_profit_minor'] * 100 / $g['verified_revenue_minor'], 2) : null;
            $result[] = $g;
        }
        $sort = ['quantity' => 'quantity', 'orders' => 'order_count', 'revenue' => 'revenue_minor', 'profit' => 'gross_profit_minor'][$d['sort'] ?? 'quantity'];
        usort($result, fn ($a, $b) => ($b[$sort] <=> $a[$sort]) ?: ($a['product_id'] <=> $b['product_id']));
        if (($d['format'] ?? '') === 'csv') {
            return response()->streamDownload(function () use ($result) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\xEF\xBB\xBF");
                fputcsv($f, ['Produk', 'Varian', 'Porsi terjual', 'Jumlah transaksi', 'Penjualan sebelum pajak', 'HPP', 'Laba kotor terverifikasi', 'Margin %', 'Transaksi HPP belum lengkap'], ',', '"', '');
                foreach ($result as $g) {
                    fputcsv($f, [$this->safe($g['name']), $this->safe($g['variant_name'] ?? ''), $g['quantity'], $g['order_count'], $g['revenue_minor'] / 100, $g['cost_minor'] / 100, $g['gross_profit_minor'] / 100, $g['margin_percent'], $g['unknown_cost_orders']], ',', '"', '');
                }fclose($f);
            }, 'laporan-produk.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $products = DB::table('products as p')->join('product_categories as c', 'c.id', '=', 'p.category_id')->leftJoin('product_categories as root', 'root.id', '=', 'c.parent_id')->where('p.tenant_id', $shop->tenant_id)->whereIn('p.id', array_column($result, 'product_id'))->get(['p.id', 'p.photo_key', 'c.menu_kind', 'root.menu_kind as root_kind'])->keyBy('id');
        $ranking = collect($result)->groupBy('product_id')->map(function ($items) use ($products, $merchant) {
            $first = $items->first();
            $p = $products->get($first['product_id']);

            return ['product_id' => $first['product_id'], 'name' => $first['name'], 'quantity' => $items->sum('quantity'), 'revenue_minor' => $items->sum('revenue_minor'), 'menu_kind' => $p?->root_kind ?? $p?->menu_kind ?? 'other', 'thumbnail_url' => $p ? ProductPhotos::urls($merchant, $p->id, $p->photo_key)['thumbnail_url'] : null];
        })->sortByDesc('quantity')->values();
        $chart = $ranking->take(10)->all();
        if ($ranking->count() > 10) {
            $chart[] = ['name' => 'Lainnya', 'quantity' => $ranking->slice(10)->sum('quantity')];
        }
        $top = ['food' => $ranking->where('menu_kind', 'food')->take(10)->values()->all(), 'beverage' => $ranking->where('menu_kind', 'beverage')->take(10)->values()->all()];
        $page = max(1, (int) $r->query('page', 1));

        return ['top_products' => $top, 'chart' => $chart, 'data' => array_slice($result, ($page - 1) * 20, 20), 'current_page' => $page, 'last_page' => max(1, (int) ceil(count($result) / 20)), 'unknown_cost_orders' => count($unknown), 'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()]];
    }

    private function safe(string $value): string
    {
        return preg_match('/^[=+@\-\t\r]/', $value) ? "'".$value : $value;
    }
}
