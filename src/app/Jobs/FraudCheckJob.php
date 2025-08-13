<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class FraudCheckJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    protected $payload;
    private string $apiKey;
    private string $apiSecret;
    private string $baseUrl;

    public function __construct($payload)
    {

        $this->apiKey = config('api.sigma_api_key');
        $this->apiSecret = config('api.sigma_api_secret');
        $this->baseUrl   = config('api.sigma_base_url');
        $this->payload   = $payload;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $url = $this->baseUrl . "/transaction-monitoring/instant";

        $header = [
            'apiKey' => $this->apiKey,
            'apiSecret' => $this->apiSecret,
            'Accept' => 'application/json',
        ];

        return Http::withHeaders($header)
            ->post($url, $this->payload)
            ->json();
    }
}
