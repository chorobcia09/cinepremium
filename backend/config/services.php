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

    /*
    | Adaptery usług zewnętrznych (NFR-ROZ-01). Sterownik wybierany zmienną środowiskową;
    | na start „fake” – prawdziwe implementacje podłączane bez zmian w serwisach.
    */
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4200'),

    'przelewy24' => [
        'driver' => env('PAYMENT_DRIVER', 'fake'),
        'merchant_id' => env('P24_MERCHANT_ID'),
        'pos_id' => env('P24_POS_ID'),
        'crc' => env('P24_CRC', 'fake-crc-key'),
        'api_key' => env('P24_API_KEY'),
        'sandbox' => env('P24_SANDBOX', true),
        // Tylko sterownik fake: auto | manual | reject (zob. FakePrzelewy24Gateway).
        'fake_refund' => env('P24_FAKE_REFUND', 'auto'),
        // NFR-BEZ-06: powiadomienia akceptowane tylko z adresów IP operatora (lista rozdzielona przecinkami).
        'allowed_ips' => array_filter(explode(',', (string) env('P24_ALLOWED_IPS', ''))),
    ],

    // Generator PDF (bilety, eksport danych RODO): widok Blade → PDF. Sterowniki: fake (sam tekst), dompdf (pełny układ z QR).
    'pdf' => [
        'driver' => env('PDF_DRIVER', 'fake'),
    ],

    'llm' => [
        'driver' => env('LLM_DRIVER', 'fake'),
        'api_key' => env('LLM_API_KEY'),
        'model' => env('LLM_MODEL'),
        // Tylko sterownik fake: opóźnienie między fragmentami (ms), żeby lokalnie zobaczyć strumieniowanie.
        'fake_delay_ms' => (int) env('LLM_FAKE_DELAY_MS', 0),
    ],

];
