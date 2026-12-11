<?php

return [
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
    'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    'tier_commission_percentages' => [
        'free' => (float) env('PAYSTACK_FREE_TIER_COMMISSION_PERCENTAGE', 15),
        'paid' => (float) env('PAYSTACK_PAID_TIER_COMMISSION_PERCENTAGE', 10),
    ],
    'checkout_expiry_minutes' => (int) env('PAYSTACK_CHECKOUT_EXPIRY_MINUTES', 60),
    'allow_test_checkout_without_subaccount' => (bool) env('PAYSTACK_ALLOW_TEST_CHECKOUT_WITHOUT_SUBACCOUNT', false),
];
