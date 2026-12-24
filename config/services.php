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

    /*
    |--------------------------------------------------------------------------
    | AI providers (bound in AppServiceProvider)
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Google Gemini (primary free-tier AI)
    |--------------------------------------------------------------------------
    | Get a free API key: https://aistudio.google.com/apikey
    | Models: https://ai.google.dev/gemini-api/docs/models
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', env('GEMINI_API_KEY')),
        'model'   => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-2'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Inbound webhooks
    |--------------------------------------------------------------------------
    | 'webhooks.secret' authenticates M-Pesa / Airtel / MTN callbacks
    | (Sledeci\KenyaPayments\Http\Middleware\VerifyWebhookToken). Required outside local/testing.
    */
    'webhooks' => [
        'secret' => env('WEBHOOK_SECRET'),
    ],

    'mailgun' => [
        // Signing key used to verify inbound-email webhooks (MailgunWebhookController).
        'webhook_signing_key' => env('MAILGUN_WEBHOOK_SIGNING_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mobile money
    |--------------------------------------------------------------------------
    */
    'mpesa' => [
        'consumer_key'    => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'shortcode'       => env('MPESA_SHORTCODE'),
        'passkey'         => env('MPESA_PASSKEY'),
    ],

    'airtel' => [
        'client_id'     => env('AIRTEL_CLIENT_ID'),
        'client_secret' => env('AIRTEL_CLIENT_SECRET'),
    ],

    'mtn_momo' => [
        'api_user'         => env('MTN_MOMO_API_USER'),
        'api_key'          => env('MTN_MOMO_API_KEY'),
        'subscription_key' => env('MTN_MOMO_SUBSCRIPTION_KEY'),
        'environment'      => env('MTN_MOMO_ENVIRONMENT', 'sandbox'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Messaging
    |--------------------------------------------------------------------------
    */
    'whatsapp' => [
        'token'           => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],

    'africas_talking' => [
        'username'  => env('AFRICAS_TALKING_USERNAME'),
        'api_key'   => env('AFRICAS_TALKING_API_KEY'),
        'sender_id' => env('AFRICAS_TALKING_SENDER_ID'),
    ],

    'exchangerate_api' => [
        'key' => env('EXCHANGERATE_API_KEY'),
    ],


    /*
    | LinkedIn: optional API posting of job ads (HR > Jobs > LinkedIn).
    | Without these values the page still offers a ready-made post and a share
    | link. author_urn is urn:li:organization:{id} for a company page, or
    | urn:li:person:{id} for a personal profile; the token needs the w_member_social
    | (or organization posting) permission from your LinkedIn developer app.
    */
    'linkedin' => [
        'access_token' => env('LINKEDIN_ACCESS_TOKEN'),
        'author_urn' => env('LINKEDIN_AUTHOR_URN'),
    ],


    // Online invoice payments (cards + M-Pesa). Keys can also be saved in Company settings.
    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
    | Dashboard briefing. Weather uses Open-Meteo (free, no key; the key switches
    | to its commercial plan) for the company city, falling back to weather_city.
    | news_feeds is a comma-separated list of RSS 2.0 feed URLs.
    */
    'dashboard' => [
        'weather_city' => env('DASHBOARD_WEATHER_CITY', 'Nairobi'),
        'open_meteo_key' => env('OPEN_METEO_API_KEY'),
        'news_feeds' => env('DASHBOARD_NEWS_FEEDS', 'https://news.google.com/rss/search?q=Kenya+business+economy&hl=en-KE&gl=KE&ceid=KE:en'),
    ],

    /*
    | Zoho Mail: inbox summary on the dashboard, and outreach emails. Create a "Self Client"
    | at api-console.zoho.com with scopes
    | ZohoMail.messages.READ,ZohoMail.messages.CREATE,ZohoMail.accounts.READ (CREATE sends),
    | swap the code for a refresh token, and take account_id from GET /api/accounts.
    | Outside the US data centre use your region's hosts (e.g. accounts.zoho.eu, mail.zoho.eu).
    */
    'zoho_mail' => [
        'client_id' => env('ZOHO_MAIL_CLIENT_ID'),
        'client_secret' => env('ZOHO_MAIL_CLIENT_SECRET'),
        'refresh_token' => env('ZOHO_MAIL_REFRESH_TOKEN'),
        'account_id' => env('ZOHO_MAIL_ACCOUNT_ID'),
        // A "Server-based Application" in the same console, so each user can connect their own mailbox.
        'connect_client_id' => env('ZOHO_CONNECT_CLIENT_ID'),
        'connect_client_secret' => env('ZOHO_CONNECT_CLIENT_SECRET'),
        'accounts_url' => env('ZOHO_ACCOUNTS_URL', 'https://accounts.zoho.com'),
        'api_url' => env('ZOHO_MAIL_API_URL', 'https://mail.zoho.com'),
    ],

    /*
    | OpenStreetMap company search for the outreach agent. overpass-api.de forbids
    | commercial use, so keep a server that allows it (or your own).
    */
    'overpass' => [
        'url' => env('OVERPASS_URL', 'https://maps.vk.com/osm/tools/overpass/api/interpreter'),
    ],

];
