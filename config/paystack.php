<?php

return [
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
    'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    'platform_commission_percentage' => (float) env('PAYSTACK_PLATFORM_COMMISSION_PERCENTAGE', 0),
    'checkout_expiry_minutes' => (int) env('PAYSTACK_CHECKOUT_EXPIRY_MINUTES', 60),
    'allow_test_checkout_without_subaccount' => (bool) env('PAYSTACK_ALLOW_TEST_CHECKOUT_WITHOUT_SUBACCOUNT', false),
];
