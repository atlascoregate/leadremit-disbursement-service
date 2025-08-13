<?php

namespace App\Services;

use App\Jobs\FraudCheckJob;

class SigmaService
{

    public function __construct()
    {

    }

    public function monitorTransaction($user, $data)
    {
        $payload = [
            "transactionData" => [
                "reference" => "ddsq925g",
                "amount" => 900,
                "receiverAccount" => "93829392233",
                "isExternalPayment" => true,
                "status" => true,
                "type" => "debit",
                "channel" => "bank transfer",
                "transactionDate" => "2025-08-08 10:30:00",
                "narration" => "some payment"
            ],
            "anonymizedUserData" => [
                "uniqueId" => "ref32rwe323r3rd4",
                "isBanned" => false,
                "isIdentityVerified" => true
            ]
        ];

        FraudCheckJob::dispatch($payload)->onConnection('disbursement')->onQueue('disbursement');
    }

}
