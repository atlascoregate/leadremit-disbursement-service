<?php


return [

    'custom_logger_url' => env('CUSTOM_LOGGER_URL'),
    'custom_logger_auth' => env('APP_ENV') == 'production' ? env('CUSTOM_LOGGER_AUTH_PROD') : env('CUSTOM_LOGGER_AUTH_STAGING'),
];
