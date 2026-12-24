<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    'cashfree' => [
        'app_id' => env('CASHFREE_APP_ID'),
        'secret_key' => env('CASHFREE_SECRET_KEY'),
        'environment' => env('CASHFREE_ENV', 'sandbox'),
        'base_url' => env('CASHFREE_BASE_URL', (env('CASHFREE_ENV') === 'production' || env('CASHFREE_ENV') === 'live') ? 'https://api.cashfree.com/pg/orders' : 'https://sandbox.cashfree.com/pg/orders'),
    ],

    'cashfree_payout' => [
        'client_id' => env('CASHFREE_PAYOUT_CLIENT_ID', env('CASHFREE_APP_ID')),
        'client_secret' => env('CASHFREE_PAYOUT_CLIENT_SECRET', env('CASHFREE_SECRET_KEY')),
        'environment' => env('CASHFREE_PAYOUT_ENV', env('CASHFREE_ENV', 'sandbox')),
        'base_url' => env('CASHFREE_PAYOUT_BASE_URL', (in_array(strtolower(env('CASHFREE_PAYOUT_ENV', env('CASHFREE_ENV', 'sandbox'))), ['production', 'live']) ? 'https://payout-api.cashfree.com' : 'https://payout-gamma.cashfree.com')),
    ],

    'smswala' => [
        'url' => env('SMSWALA_API_URL', 'https://sms.smswala.in/app/smsapi/index.php'),
        'key' => env('SMSWALA_API_KEY'),
        'campaign' => env('SMSWALA_CAMPAIGN', '16867'),
        'routeid' => env('SMSWALA_ROUTE_ID', '30'),
        'senderid' => env('SMSWALA_SENDER_ID', 'LCARRY'),
        'template_id' => env('SMSWALA_TEMPLATE_ID', '1707177407603964179'),
    ],

];
