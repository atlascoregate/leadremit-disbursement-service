<?php

use Jaeger\Config;

return [
    'service_name' => env('JAEGER_SERVICE_NAME', env('sarepay-disbursement-production', 'Laravel')),

    'config' => [
        'sampler' => [
            'type'  => \Jaeger\SAMPLER_TYPE_PROBABILISTIC,
            'param' => env('JAEGER_SAMPLE_RATE', 1),
        ],
        'local_agent' => [
            'reporting_host' => env('JAEGER_HOST', '44.222.214.196'),
            'reporting_port' => env('JAEGER_PORT', 6831),
        ],
        'dispatch_mode' => Config::ZIPKIN_OVER_COMPACT_UDP,
    ],

    'listeners' => [
        'http' => [
            'enabled' => env('JAEGER_HTTP_LISTENER_ENABLED', true),
            'handler' => \Chocofamilyme\LaravelJaeger\JaegerMiddleware::class,
        ],
        'console' => [
            'enabled' => env('JAEGER_CONSOLE_LISTENER_ENABLED', false),
            'handler' => \Chocofamilyme\LaravelJaeger\Listeners\CommandListener::class,
        ],
        'query' => [
            'enabled' => env('JAEGER_QUERY_LISTENER_ENABLED', true),
            'handler' => \Chocofamilyme\LaravelJaeger\Listeners\QueryListener::class,
        ],
        'job' => [
            'enabled' => env('JAEGER_JOB_LISTENER_ENABLED', true),
            'handler' => \Chocofamilyme\LaravelJaeger\Listeners\JobListener::class,
        ],
    ],
];