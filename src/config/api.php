<?php


return [

    'custom_logger_url' => env('CUSTOM_LOGGER_URL'),
    'custom_logger_auth' => env('APP_ENV') == 'production' ? env('CUSTOM_LOGGER_AUTH_PROD') : env('CUSTOM_LOGGER_AUTH_STAGING'),
    'fraud_service_url' => env('FRAUD_SERVICE_URL'),
    'fraud_service_client_key' => env('FRAUD_SERVICE_CLIENT_KEY'),
    'fraud_service_client_secret' => env('FRAUD_SERVICE_CLIENT_SECRET'),
];
