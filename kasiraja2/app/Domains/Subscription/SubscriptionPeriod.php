<?php

namespace App\Domains\Subscription;

use Carbon\Carbon;
use Carbon\CarbonInterface;

final class SubscriptionPeriod
{
    public static function end(CarbonInterface $start, int $periods, string $unit, int $days = 30, ?int $anchor = null): Carbon
    {
        $start = Carbon::instance($start);
        if ($unit === 'day') {
            return $start->copy()->addDays($days * $periods);
        }
        $end = $start->copy()->startOfMonth()->addMonths($periods);

        return $end->day(min($anchor ?? $start->day, $end->daysInMonth))
            ->setTime($start->hour, $start->minute, $start->second);
    }
}
