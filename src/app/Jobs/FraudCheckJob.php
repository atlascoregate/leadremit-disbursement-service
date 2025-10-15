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

        $this->sendLogs("sarepay disbursement service fraud check client key:: " . $client_key . " and client secret:: " . $client_secret);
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
        $is_rejected = $this->isPaymentRejected($response);

        if ($is_rejected == true) {
            $transaction->is_flagged = true;
            $transaction->save();
        }

        return;
    }

    private function isPaymentRejected($fraud_check)
    {
        if ($fraud_check['status'] && $fraud_check['data']['action']['result'] == 'rejected') return true;
        else return false;
    }

    private function sendLogs($payload)
    {
        $url = config('api.custom_logger_url');
        $headers = [
            "Content-Type: application/octet-stream",
            "Authorization: Bearer " . config('api.custom_logger_auth')
        ];

        $ch = curl_init($url);

        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        curl_close($ch);
    }
}
