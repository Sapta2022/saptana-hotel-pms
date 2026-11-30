<?php

return [
    // Phase 2: Razorpay. Leave empty until you have keys; the app then runs in "demo payment" mode.
    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    // Phase 2: WhatsApp Cloud API (or any messaging partner). Empty = messages are only logged.
    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],

    // Staff push alerts (Web Push / VAPID). Empty = in-app alerts only.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:info@saptana.in'),
    ],

    // Phase 8: channel manager (Channex, SiteMinder, eZee ...). Empty = adapter placeholder only.
    'channel_manager' => [
        'driver' => env('CHANNEL_MANAGER_DRIVER', 'none'),
        'api_key' => env('CHANNEL_MANAGER_API_KEY'),
    ],
];
