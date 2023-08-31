<?php

namespace App\Services\PayoutService;

use App\Models\Transaction;
use App\Services\PayoutService\Payout;
use App\Exceptions\ApiException;

class PayoutWebhook extends Payout
{
    public $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function run()
    {
        $transaction = Transaction::where('provider_reference', $this->data['data']['internalReference'])->first();
        if(!$transaction) throw new ApiException('Transaction not found');
        if($transaction->isFinal()) throw new ApiException('Transaction already processed');
        $transaction =  (new PayoutTransferProcessor($transaction))->requery();
        return $transaction->cleanResponse();
    }
}
