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

    'google' => [
        'client_id'        => env('GOOGLE_CLIENT_ID'),
        'client_secret'    => env('GOOGLE_CLIENT_SECRET'),
        'redirect'         => env('GOOGLE_REDIRECT_URL'),
        'webhook_token'    => env('GOOGLE_WEBHOOK_TOKEN'),
        'calendar_id'      => env('GOOGLE_CALENDAR_ID'),
    ],

    'safepay' => [
        'merchant_key'   => env('SAFEPAY_MERCHANT_KEY'),
        'api_key'        => env('SAFEPAY_API_KEY'),
        'secret_key'     => env('SAFEPAY_SECRET_KEY'),
        'webhook_secret' => env('SAFEPAY_WEBHOOK_SECRET'),
        'environment'    => env('SAFEPAY_ENV', 'sandbox'),
        'checkout_source' => env('SAFEPAY_CHECKOUT_SOURCE', 'hosted'),
        'include_order_id' => env('SAFEPAY_INCLUDE_ORDER_ID', false),
        'ca_bundle'      => env('SAFEPAY_CA_BUNDLE'),
        'disable_ssl_verify' => env('SAFEPAY_DISABLE_SSL_VERIFY', false),
    ],

    'turnstile' => [
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
    ],

    'facebook' => [
        'page_id'            => env('FACEBOOK_PAGE_ID'),
        'page_access_token'  => env('FACEBOOK_PAGE_ACCESS_TOKEN'),
    ],

    'instagram' => [
        'business_account_id' => env('INSTAGRAM_BUSINESS_ACCOUNT_ID'),
        'access_token'        => env('INSTAGRAM_ACCESS_TOKEN'),
    ],

    'linkedin' => [
        'access_token'     => env('LINKEDIN_ACCESS_TOKEN'),
        'organization_urn' => env('LINKEDIN_ORGANIZATION_URN'),
    ],

];
