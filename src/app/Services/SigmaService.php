<?php

namespace App\Services;

use App\Jobs\FraudCheckJob;

class SigmaService
{

    public function monitorTransaction($data, $reference, $transaction)
    {
        //if (env("APP_ENV") == 'local') return $this->mockFraudServiceResponse();

        $payload = [
            "reference" => $reference,
            "customer_reference" => $data['customer_reference'],
            "amount" => $data['amount'],
            "receiverAccount" => $data['account_number'],
            "type" => "debit",
            "channel" => "bank transfer",
        ];

        // $endpoint = config('api.fraud_service_url') . "/transaction-monitoring/disbursement";
        // $client_key = config('api.fraud_service_client_key');
        // $client_secret = config('api.fraud_service_client_secret');

        // $header = [
        //     'Content-type' => 'application/json',
        //     'client-key' => base64_encode($client_key . ";" . $client_secret),
        //     'Accept' => 'application/json',
        // ];

        // $response = \Illuminate\Support\Facades\Http::withHeaders($header)
        //     ->post($endpoint, $payload)
        //     ->json();

        // return $this->handleFraudCheckResponse($response, $transaction);

        return FraudCheckJob::dispatch($payload)->onConnection('fraudcheck')->onQueue('fraudcheck');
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

    private function handleFraudCheckResponse($response, $transaction)
    {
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

    private function sendFlaggedTransactionMail() {

    }
}
