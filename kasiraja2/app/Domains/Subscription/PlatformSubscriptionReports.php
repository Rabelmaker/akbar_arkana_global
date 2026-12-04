<?php

namespace App\Domains\Subscription;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlatformSubscriptionReports
{
    public function show(Request $request)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d'],
            'include_demo' => ['nullable', 'boolean'], 'format' => ['nullable', 'in:csv'],
        ]);
        $today = CarbonImmutable::now(config('platform.timezone'))->startOfDay();
        $start = isset($data['start']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['start'], $today->timezone) : $today->startOfMonth();
        $end = isset($data['end']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['end'], $today->timezone) : $today;
        if ($end->lt($start) || $start->diffInDays($end) > 91) {
            throw ValidationException::withMessages(['end' => 'Pilih rentang berurutan maksimal 92 hari.']);
        }
        $includeDemo = (bool) ($data['include_demo'] ?? false);
        $report = DB::transaction(function () use ($start, $end, $includeDemo): array {
            $daily = [];
            $case = 'CASE';
            $bindings = [];
            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $daily[$day->toDateString()] = ['date' => $day->toDateString(), 'payments' => 0, 'amount_minor' => 0, 'refunds' => 0, 'refund_minor' => 0, 'net_minor' => 0];
                $case .= ' WHEN e.created_at >= ? AND e.created_at < ? THEN ?';
                array_push($bindings, $day->utc()->toDateTimeString(), $day->addDay()->utc()->toDateTimeString(), $day->toDateString());
            }
            $query = $this->owners(DB::table('platform_subscription_events as e')->join('tenants as t', 't.id', '=', 'e.tenant_id'), $includeDemo)
                ->where('e.kind', 'payment_verified')->where('e.created_at', '>=', $start->utc())->where('e.created_at', '<', $end->addDay()->utc());
            $paying = (clone $query)->distinct()->count('e.tenant_id');
            foreach ($query->selectRaw($case.' END as local_date', $bindings)
                ->selectRaw('COUNT(*) as payments, SUM(e.amount_minor) as amount_minor')->groupBy('local_date')->get() as $row) {
                $daily[$row->local_date]['payments'] = (int) $row->payments;
                $daily[$row->local_date]['amount_minor'] = (int) $row->amount_minor;
            }
            $refunds = $this->owners(DB::table('platform_subscription_events as e')->join('tenants as t', 't.id', '=', 'e.tenant_id'), $includeDemo)
                ->where('e.kind', 'payment_reversed')->where('e.created_at', '>=', $start->utc())->where('e.created_at', '<', $end->addDay()->utc());
            foreach ($refunds->selectRaw($case.' END as local_date', $bindings)->selectRaw('COUNT(*) as refunds, SUM(e.amount_minor) as refund_minor')->groupBy('local_date')->get() as $row) {
                $daily[$row->local_date]['refunds'] = (int) $row->refunds;
                $daily[$row->local_date]['refund_minor'] = (int) $row->refund_minor;
            }
            foreach ($daily as &$row) {
                $row['net_minor'] = $row['amount_minor'] - $row['refund_minor'];
            }
            unset($row);
            $subscriptions = $this->owners(DB::table('tenant_subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id'), $includeDemo);
            $current = $subscriptions->selectRaw("SUM(CASE WHEN s.status = 'active' AND (s.ends_at IS NULL OR s.ends_at > ?) THEN 1 ELSE 0 END) as active_tenants,
                SUM(CASE WHEN s.status = 'trial' AND (s.ends_at IS NULL OR s.ends_at > ?) THEN 1 ELSE 0 END) as trial_tenants,
                SUM(CASE WHEN s.status IN ('active', 'trial') AND s.ends_at <= ? THEN 1 ELSE 0 END) as expired_tenants", [now(), now(), now()])->first();

            return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'timezone' => $start->timezoneName,
                'include_demo' => $includeDemo, 'daily' => array_values($daily),
                'totals' => ['payments' => array_sum(array_column($daily, 'payments')), 'amount_minor' => array_sum(array_column($daily, 'amount_minor')), 'paying_tenants' => $paying,
                    'refunds' => array_sum(array_column($daily, 'refunds')), 'refund_minor' => array_sum(array_column($daily, 'refund_minor')), 'net_minor' => array_sum(array_column($daily, 'net_minor'))],
                'current' => ['active_tenants' => (int) $current->active_tenants, 'trial_tenants' => (int) $current->trial_tenants, 'expired_tenants' => (int) $current->expired_tenants],
                'as_of' => now()->toIso8601String()];
        });
        if (($data['format'] ?? null) !== 'csv') {
            return response()->json($report)->header('Cache-Control', 'no-store');
        }

        return response()->streamDownload(function () use ($report): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Tanggal ('.$report['timezone'].')', 'Pembayaran terverifikasi', 'Nominal IDR', 'Cakupan', 'Koreksi / refund', 'Refund IDR', 'Bersih IDR'], ',', '"', '');
            foreach ($report['daily'] as $row) {
                fputcsv($file, [$row['date'], $row['payments'], number_format($row['amount_minor'] / 100, 2, '.', ''), $report['include_demo'] ? 'Termasuk demo' : 'Tanpa demo', $row['refunds'], number_format($row['refund_minor'] / 100, 2, '.', ''), number_format($row['net_minor'] / 100, 2, '.', '')], ',', '"', '');
            }
            fclose($file);
        }, 'langganan-'.$report['start'].'-'.$report['end'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function owners(Builder $query, bool $includeDemo): Builder
    {
        $query->where('t.is_sandbox', false);

        return $query->join('users as owner', 'owner.id', '=', 't.owner_id')
            ->when(! $includeDemo, fn (Builder $query) => $query->where('owner.is_demo_account', false));
    }
}
