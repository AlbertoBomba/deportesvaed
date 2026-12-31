<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'test_mode' => env('STRIPE_TEST_MODE', true),
    ],

    'jim_sports' => [
        'key' => env('JIM_SPORTS_API_KEY'),
        'auto_import' => env('JIM_SPORTS_AUTO_IMPORT', false),
        'product_type' => env('JIM_SPORTS_PRODUCT_TYPE'),
    ],

    'quote_alert_email' => env('QUOTE_ALERT_EMAIL'),

    'quote_notification_email' => env('QUOTE_NOTIFICATION_EMAIL', 'gestion@vaed.es'),

    'contact_email' => env('CONTACT_EMAIL', 'gestion@vaed.es'),

    'shared_payment_alert_email' => env('SHARED_PAYMENT_ALERT_EMAIL', 'gestion@vaed.es'),

    'order_notification_email' => env('ORDER_NOTIFICATION_EMAIL', 'gestion@vaed.es'),

];
