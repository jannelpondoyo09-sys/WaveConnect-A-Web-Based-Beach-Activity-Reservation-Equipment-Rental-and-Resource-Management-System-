<?php

return [
    'late_fee_per_hour' => env('RENTAL_LATE_FEE_PER_HOUR', 50),
    'allow_counter_payment' => env('RENTAL_ALLOW_COUNTER_PAYMENT', false),
    'payment_methods' => [
        'gcash' => [
            'label' => 'GCash',
            'account_name' => env('PAYMENT_GCASH_ACCOUNT_NAME', env('PAYMENT_ACCOUNT_NAME', '')),
            'account_number' => env('PAYMENT_GCASH_ACCOUNT_NUMBER', env('PAYMENT_ACCOUNT_NUMBER', '')),
            'bank_name' => '',
            'qr_image' => env('PAYMENT_GCASH_QR_IMAGE', ''),
        ],
        'maya' => [
            'label' => 'Maya',
            'account_name' => env('PAYMENT_MAYA_ACCOUNT_NAME', env('PAYMENT_ACCOUNT_NAME', '')),
            'account_number' => env('PAYMENT_MAYA_ACCOUNT_NUMBER', env('PAYMENT_ACCOUNT_NUMBER', '')),
            'bank_name' => '',
            'qr_image' => env('PAYMENT_MAYA_QR_IMAGE', ''),
        ],
        'bank_transfer' => [
            'label' => 'Bank transfer',
            'account_name' => env('PAYMENT_BANK_ACCOUNT_NAME', ''),
            'account_number' => env('PAYMENT_BANK_ACCOUNT_NUMBER', ''),
            'bank_name' => env('PAYMENT_BANK_NAME', ''),
            'qr_image' => env('PAYMENT_BANK_QR_IMAGE', ''),
        ],
    ],
    'demo_mode' => env('APP_ENV') === 'local' && filter_var(env('PAYMENT_DEMO_MODE', false), FILTER_VALIDATE_BOOLEAN),
];
