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
        $endpoint = config('api.fraud_service_url') . "/transaction-monitoring/disbursement";
        $client_key = config('api.fraud_service_client_key');
        $client_secret = config('api.fraud_service_client_secret');

        Log::info("fraud check endpoint... " . $endpoint);
        Log::info("fraud check payload... " . json_encode($this->payload));

        $header = [
            'Content-type' => 'application/json',
            'client-key' => base64_encode($client_key . ";" . $client_secret),
            'Accept' => 'application/json',
        ];

        $response = Http::withHeaders($header)
            ->post($endpoint, $this->payload)
            ->json();

        Log::info("fraud check response... " . json_encode($response));

        return $this->handleFraudCheckResponse($response, $this->payload['reference']);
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
