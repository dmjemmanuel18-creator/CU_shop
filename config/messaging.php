<?php

return [
    // 'log' writes WhatsApp/Telegram messages to laravel.log; 'live' sends via configured WhatsApp/Telegram APIs.
    'driver' => env('MESSAGING_DRIVER', 'log'),

    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),
    ],

    'telegram' => [
        'enabled' => (bool) env('TELEGRAM_ENABLED', false),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'base_url' => env('TELEGRAM_BASE_URL', 'https://api.telegram.org'),
    ],
];
