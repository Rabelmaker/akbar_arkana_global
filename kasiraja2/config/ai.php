<?php

$workspace = env('QWEN_WORKSPACE_ID', '');

return [
    'enabled' => (bool) env('AI_ENABLED', true),
    'api_key' => env('QWEN_API_KEY', ''),
    'model' => env('QWEN_MODEL', 'qwen4-max'),
    'base_url' => env('QWEN_BASE_URL', $workspace ? "https://{$workspace}.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1" : 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1'),
    'timeout' => (int) env('QWEN_TIMEOUT', 30),
    'daily_limit' => (int) env('AI_DAILY_REQUEST_LIMIT', 200),
    'waiter' => (bool) env('AI_WAITER_ENABLED', true),
    'translations' => (bool) env('AI_TRANSLATIONS_ENABLED', true),
];
