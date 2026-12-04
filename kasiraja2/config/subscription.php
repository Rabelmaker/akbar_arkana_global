<?php

return [
    'product_limit' => (int) env('KASIRAJA_DEFAULT_PRODUCT_LIMIT', 250),
    'merchant_limit' => (int) env('KASIRAJA_DEFAULT_MERCHANT_LIMIT', 3),
    'bootstrap' => [
        'name' => env('KASIRAJA_DEFAULT_PLAN_NAME', 'Starter'),
        'user_limit' => (int) env('KASIRAJA_DEFAULT_USER_LIMIT', 15),
        'trial_days' => (int) env('KASIRAJA_DEFAULT_TRIAL_DAYS', 30),
        'staff_invitations' => (bool) env('KASIRAJA_DEFAULT_STAFF_INVITATIONS', true),
    ],
];
