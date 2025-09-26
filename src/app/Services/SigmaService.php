<?php

namespace App\Services;

use App\Jobs\FraudCheckJob;

class SigmaService
{

    public function monitorTransaction($data, $reference, $date, $user)
    {

        $payload = [
            "reference" => $reference,
            "customer_reference" => $user->email,
            "amount" => $data['amount'],
            "receiverAccount" => $data['account_number'],
            "type" => "debit",
            "channel" => "bank transfer",
            "transactionDate" => $date,
        ];


        return FraudCheckJob::dispatch($payload)->onConnection('disbursementfraudcheck')->onQueue('disbursementfraudcheck');
    }

}
