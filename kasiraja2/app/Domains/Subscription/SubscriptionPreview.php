<?php

namespace App\Domains\Subscription;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionPreview
{
    public function show(Request $r, int $tenant): array
    {
        abort_unless($r->user()?->is_platform_admin, 403);
        $d = $r->validate(['subscription_plan_id' => 'required|integer', 'periods' => 'required|integer|between:1,36', 'starts_on' => 'nullable|date_format:Y-m-d']);
        $plan = StorePlanCatalog::query()->where('id', $d['subscription_plan_id'])->firstOrFail();
        $sub = DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->first();

        return self::calculate($tenant, $plan, $sub, $d);
    }

    public static function calculate(int $tenant, object $plan, ?object $sub, array $d): array
    {
        $tz = DB::table('merchants')->where('tenant_id', $tenant)->value('timezone') ?? 'Asia/Jakarta';
        $start = empty($d['starts_on']) ? now($tz) : Carbon::createFromFormat('!Y-m-d', $d['starts_on'], $tz);
        $renewing = false;
        if ($sub && $sub->status === 'active' && $sub->subscription_plan_id === $plan->id) {
            abort_if($sub->ends_at === null, 409, 'Langganan tidak terbatas.');
            $paid = Carbon::parse($sub->ends_at, 'UTC')->setTimezone($tz);
            if ($paid->gt(now($tz))) {
                $start = $paid;
                $renewing = true;
            }
        }
        $anchor = $renewing ? ($sub->billing_anchor ?? $start->day) : $start->day;
        $end = SubscriptionPeriod::end($start, $d['periods'], $plan->period_unit ?? 'day', $plan->billing_days, $anchor);

        return ['starts_at' => $start->copy()->utc()->toDateTimeString(), 'ends_at' => $end->utc()->toDateTimeString(), 'timezone' => $tz,
            'billing_anchor' => $anchor, 'total_minor' => $plan->price_minor * $d['periods'], 'periods' => $d['periods'], 'period_unit' => $plan->period_unit ?? 'day'];
    }
}
