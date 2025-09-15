<?php

namespace App\Services;

use App\Jobs\FraudCheckJob;

class SigmaService
{

    public function monitorTransaction($data, $reference, $date)
    {

        $payload = [
            "reference" => $reference,
            "customer_reference" => $data['customer_reference'],
            "amount" => $data['amount'],
            "receiverAccount" => $data['account_number'],
            "type" => "credit",
            "channel" => "bank transfer",
            "transactionDate" => $date,
        ];


        return FraudCheckJob::dispatch($payload)->onConnection('disbursementfraudcheck')->onQueue('disbursementfraudcheck');
    }

}
