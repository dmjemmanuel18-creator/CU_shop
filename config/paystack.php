<?php

return [
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
    'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    'tier_commission_percentages' => [
        'basic' => (float) env('PAYSTACK_BASIC_TIER_COMMISSION_PERCENTAGE', env('PAYSTACK_FREE_TIER_COMMISSION_PERCENTAGE', 15)),
        'paid' => (float) env('PAYSTACK_PAID_TIER_COMMISSION_PERCENTAGE', 10),
    ],
    // Direct sellers (no shop): Free tier (higher commission, capped listings) and Plus tier (lower commission, unlimited, verification).
    'direct_free_commission_percentage' => (float) env('PAYSTACK_DIRECT_FREE_COMMISSION_PERCENTAGE', env('PAYSTACK_NO_SHOP_COMMISSION_PERCENTAGE', 20)),
    'direct_free_product_limit' => (int) env('PAYSTACK_DIRECT_FREE_PRODUCT_LIMIT', 10),
    'direct_plus_commission_percentage' => (float) env('PAYSTACK_DIRECT_PLUS_COMMISSION_PERCENTAGE', 15),
    'direct_plus_plan_code' => env('PAYSTACK_DIRECT_PLUS_PLAN_CODE'),
    'direct_plus_plan_price' => (int) env('PAYSTACK_DIRECT_PLUS_PLAN_PRICE', 3000),
    'basic_plan_code' => env('PAYSTACK_BASIC_PLAN_CODE', 'PLN_9tlnvxnpbcyd1o0'),
    'basic_plan_price' => (int) env('PAYSTACK_BASIC_PLAN_PRICE', 2500),
    'pro_plan_code' => env('PAYSTACK_PRO_PLAN_CODE'),
    'pro_plan_price' => (int) env('PAYSTACK_PRO_PLAN_PRICE', 5000),
    'basic_product_limit' => (int) env('PAYSTACK_BASIC_PRODUCT_LIMIT', env('PAYSTACK_FREE_PRODUCT_LIMIT', 10)),
    'free_product_limit' => (int) env('PAYSTACK_BASIC_PRODUCT_LIMIT', env('PAYSTACK_FREE_PRODUCT_LIMIT', 10)),
    'checkout_expiry_minutes' => (int) env('PAYSTACK_CHECKOUT_EXPIRY_MINUTES', 60),
    'allow_test_checkout_without_subaccount' => (bool) env('PAYSTACK_ALLOW_TEST_CHECKOUT_WITHOUT_SUBACCOUNT', false),
];
