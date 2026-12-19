<?php

use App\Domains\Subscription\SubscriptionPeriod;
use Carbon\Carbon;

test('calendar subscription periods preserve their billing day across February', function () {
    $start = Carbon::parse('2028-01-31 12:00:00', 'Asia/Jakarta');
    $february = SubscriptionPeriod::end($start, 1, 'month');
    expect($february->format('Y-m-d H:i'))->toBe('2028-02-29 12:00');
    expect(SubscriptionPeriod::end($february, 1, 'month', 30, 31)->format('Y-m-d'))->toBe('2028-03-31');
    expect(SubscriptionPeriod::end($start, 2, 'month')->format('Y-m-d'))->toBe('2028-03-31');
    expect(SubscriptionPeriod::end($start, 1, 'day', 30)->format('Y-m-d'))->toBe('2028-03-01');
});
