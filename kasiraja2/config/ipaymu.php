<?php

return [
    'enabled' => env('APP_ENV') !== 'testing' && env('IPAYMU_SANDBOX_ENABLED', false),
    'va' => env('IPAYMU_SANDBOX_VA'),
    'key' => env('IPAYMU_SANDBOX_KEY'),
];
