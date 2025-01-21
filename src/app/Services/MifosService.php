<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class MifosService
{

    private string $accessKey;

    private string $baseUrl;

    public function __construct()
    {
        $this->accessKey = config('mifos.access_key');
        $this->baseUrl   = config('mifos.base_url');
    }

    public function hold($payload)
    {
        $holdUrl = sprintf('%s/api/transaction/hold', $this->baseUrl);

        $header = [
            'apiKey' => $this->accessKey,
            'Accept' => 'application/json',
        ];

        return Http::withHeaders($header)
            ->post($holdUrl, $payload)
            ->json();
    }


}
