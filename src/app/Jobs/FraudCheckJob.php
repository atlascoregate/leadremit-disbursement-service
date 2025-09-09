<?php

namespace App\Jobs;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FraudCheckJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    protected $payload;

    public function __construct($payload)
    {
        $this->payload = $payload;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // if (env("APP_ENV") == 'local') return $this->mockFraudServiceResponse();

        $endpoint = config('api.fraud_service_url') . "/transaction-monitoring/disbursement";
        $client_key = config('api.fraud_service_client_key');
        $client_secret = config('api.fraud_service_client_secret');

        $header = [
            'Content-type' => 'application/json',
            'client-key' => base64_encode($client_key . ";" . $client_secret),
            'Accept' => 'application/json',
        ];

        $response = Http::withHeaders($header)
            ->post($endpoint, $this->payload)
            ->json();

        Log::info("fraud check response... " . json_encode($response));
        // return (new SigmaService($response))->run();

        return $this->handleFraudCheckResponse($response, $this->payload['reference']);
    }

    private function mockFraudServiceResponse()
    {
        if (rand(0, 1)) {
            $data = [
                "action" =>  [
                    "result" => "approved",
                    "code" => 1
                ],
                "reason" =>  [
                    "code" => "100",
                    "severity" => "low"
                ]
            ];
        } else {
            $data = [
                "action" =>  [
                    "result" => "rejected",
                    "code" => 0
                ],
                "reason" =>  [
                    "code" => "1000",
                    "severity" => "high"
                ]
            ];
        }

        return [
            "status" => true,
            "message" => "Transaction monitoring successful",
            "data" => $data
        ];
    }

    private function handleFraudCheckResponse($response, $reference)
    {
        $transaction = Transaction::where("reference", $reference)->first();
        $is_approved = $this->isPaymentApproved($response);

        if ($is_approved == false) {
            $transaction->is_flagged = true;
            $transaction->save();
        }

        return;
    }

    private function isPaymentApproved($fraud_check)
    {

        if (!$fraud_check['status']) {
            return null;
        } else {
            if ($fraud_check['data']['action']['result'] == 'approved') return true;
            else return false;
        }
    }
}
