<?php

namespace App\Services\Fincra;

use App\Models\Transaction;
use App\Services\Fincra\Fincra;
use App\Exceptions\ApiException;

class FincraWebhook extends Fincra
{
    public $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function run()
    {
        $transaction = Transaction::where('chanel_reference', $this->data['data']['reference'])->first();
        if(!$transaction) throw new ApiException('Transaction not found');
        if($transaction->isFinal()) throw new ApiException('Transaction already processed');
        $transaction =  (new FincraTransferProcessor($transaction))->requery();
        return $transaction->cleanResponse();
    }
}
