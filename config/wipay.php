<?php

$environment = env('WIPAY_ENVIRONMENT', 'sandbox');

return [
    'environment' => $environment,
    'country_code' => env('WIPAY_COUNTRY_CODE', 'TT'),
    'currency' => env('WIPAY_CURRENCY', 'TTD'),
    'fee_structure' => env('WIPAY_FEE_STRUCTURE', 'merchant_absorb'),
    'origin' => env('WIPAY_ORIGIN', config('app.name', 'Laravel')),
    'timeout' => (int) env('WIPAY_TIMEOUT', 15),

    'platform' => [
        'account_number' => env('WIPAY_ACCOUNT_NUMBER'),
        'api_key' => env('WIPAY_API_KEY'),
        'webhook_secret' => env('WIPAY_WEBHOOK_SECRET'),
        'payment_link_url' => env('WIPAY_PAYMENT_LINK_URL'),
        'scan_to_pay_url' => env('WIPAY_SCAN_TO_PAY_URL'),
    ],

    'markets' => [
        'BB' => [
            'request_url' => env('WIPAY_BB_REQUEST_URL', 'https://bb.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_BB_CURRENCY', 'BBD'),
        ],
        'GY' => [
            'request_url' => env('WIPAY_GY_REQUEST_URL', 'https://gy.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_GY_CURRENCY', 'GYD'),
        ],
        'JM' => [
            'request_url' => env('WIPAY_JM_REQUEST_URL', 'https://jm.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_JM_CURRENCY', 'JMD'),
        ],
        'TT' => [
            'request_url' => env('WIPAY_TT_REQUEST_URL', 'https://tt.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_TT_CURRENCY', 'TTD'),
        ],
    ],

    'request_url' => env('WIPAY_REQUEST_URL'),

    'webhook' => [
        'enabled' => (bool) env('WIPAY_WEBHOOK_ENABLED', false),
        'path' => env('WIPAY_WEBHOOK_PATH', 'wipay/webhook'),
        'throttle' => env('WIPAY_WEBHOOK_THROTTLE', '60,1'),
    ],

    'hash' => [
        'total_candidates' => true,
        'allow_webhook_api_key_fallback' => false,
    ],
];
