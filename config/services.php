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

    // Free addresses to suggest while people type, loaded by php artisan app:load-addresses.
    // Which ones: the first digits of the zip codes, separated by commas, such as 410,45202.
    'addresses' => [
        'zip_codes' => env('ADDRESS_ZIP_CODES', ''),
        'list_url' => 'https://overturemaps-us-west-2.s3.us-west-2.amazonaws.com',
        'bucket' => 's3://overturemaps-us-west-2',
        'region' => 'us-west-2',
    ],

];
