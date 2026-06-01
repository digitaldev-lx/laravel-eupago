<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | While you're developing your application, you might want to use the
    | sandbox environment. When your application is ready for production
    | switch to the production environment for making real payments.
    |
    | Environments:
    |   - test: https://sandbox.eupago.pt/clientes/rest_api
    |   - prod: https://clientes.eupago.pt/clientes/rest_api
    |
    */

    'env' => env('EUPAGO_ENV', 'test'),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    */

    'api_key' => env('EUPAGO_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Channel
    |--------------------------------------------------------------------------
    */

    'channel' => env('EUPAGO_CHANNEL', 'demo'),

    /*
    |--------------------------------------------------------------------------
    | Callback IP Allowlist
    |--------------------------------------------------------------------------
    |
    | Optional origin authentication for the callback endpoint. Provide a
    | comma-separated list of EuPago callback source IPs in EUPAGO_ALLOWED_IPS
    | to reject requests from any other address. Leave empty to accept all
    | (default — keeps existing installations working).
    |
    */

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('EUPAGO_ALLOWED_IPS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Callback Logging
    |--------------------------------------------------------------------------
    |
    | When enabled, a redacted callback summary is logged (never the API key
    | or the full URL/payload). Set to false to disable callback logging.
    |
    */

    'log_callbacks' => env('EUPAGO_LOG_CALLBACKS', true),

];
