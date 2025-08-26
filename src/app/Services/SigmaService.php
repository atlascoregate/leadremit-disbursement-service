<?php

namespace App\Services;

use App\Jobs\FraudCheckJob;

class SigmaService
{

    public function monitorTransaction($data, $reference)
    {
        $payload = [
            "customer_reference" => $data['customer_reference'] ?? $reference,
            "amount" => $data['amount'],
            "receiverAccount" => $data['account_number'],
            "type" => "debit",
            "channel" => "bank transfer",
        ];

        return FraudCheckJob::dispatch($payload)->onConnection('fraudcheck')->onQueue('fraudcheck');
    }
}
