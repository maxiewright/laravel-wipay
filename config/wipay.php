<?php

use Illuminate\Support\Env;

$environment = Env::get('WIPAY_ENVIRONMENT', 'sandbox');

return [
    'environment' => $environment,
    'country_code' => Env::get('WIPAY_COUNTRY_CODE', 'TT'),
    'currency' => Env::get('WIPAY_CURRENCY', 'TTD'),
    'fee_structure' => Env::get('WIPAY_FEE_STRUCTURE', 'merchant_absorb'),
    'origin' => Env::get('WIPAY_ORIGIN', config('app.name', 'Laravel')),
    'connect_timeout' => (int) Env::get('WIPAY_CONNECT_TIMEOUT', 5),
    'timeout' => (int) Env::get('WIPAY_TIMEOUT', 15),

    'platform' => [
        'account_number' => Env::get('WIPAY_ACCOUNT_NUMBER'),
        'api_key' => Env::get('WIPAY_API_KEY'),
        'webhook_secret' => Env::get('WIPAY_WEBHOOK_SECRET'),
        'payment_link_url' => Env::get('WIPAY_PAYMENT_LINK_URL'),
        'scan_to_pay_url' => Env::get('WIPAY_SCAN_TO_PAY_URL'),
    ],

    'markets' => [
        'BB' => [
            'request_url' => Env::get('WIPAY_BB_REQUEST_URL', 'https://bb.wipayfinancial.com/plugins/payments/request'),
            'currency' => Env::get('WIPAY_BB_CURRENCY', 'BBD'),
        ],
        'GY' => [
            'request_url' => Env::get('WIPAY_GY_REQUEST_URL', 'https://gy.wipayfinancial.com/plugins/payments/request'),
            'currency' => Env::get('WIPAY_GY_CURRENCY', 'GYD'),
        ],
        'JM' => [
            'request_url' => Env::get('WIPAY_JM_REQUEST_URL', 'https://jm.wipayfinancial.com/plugins/payments/request'),
            'currency' => Env::get('WIPAY_JM_CURRENCY', 'JMD'),
        ],
        'TT' => [
            'request_url' => Env::get('WIPAY_TT_REQUEST_URL', 'https://tt.wipayfinancial.com/plugins/payments/request'),
            'currency' => Env::get('WIPAY_TT_CURRENCY', 'TTD'),
        ],
    ],

    'request_url' => Env::get('WIPAY_REQUEST_URL'),

    'webhook' => [
        'enabled' => (bool) Env::get('WIPAY_WEBHOOK_ENABLED', false),
        'path' => Env::get('WIPAY_WEBHOOK_PATH', 'wipay/webhook'),
        'throttle' => Env::get('WIPAY_WEBHOOK_THROTTLE', '60,1'),
        'signature_version' => Env::get('WIPAY_WEBHOOK_SIGNATURE_VERSION', 'v1'),
        'timestamp_tolerance' => (int) Env::get('WIPAY_WEBHOOK_TIMESTAMP_TOLERANCE', 300),
        'allow_api_key_fallback' => (bool) Env::get('WIPAY_WEBHOOK_ALLOW_API_KEY_FALLBACK', false),
    ],

    'hash' => [
        'total_candidates' => true,
    ],
];
