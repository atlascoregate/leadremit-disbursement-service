<?php

namespace App\Services\VFD;

use App\Trait\TransferTrait;
use App\Jobs\DisbursementJob;
use App\Enum\TransactionStatus;
use App\Exceptions\ApiException;

class VFDTransfer extends VFD
{
    use TransferTrait;
    public $user;
    public $data;
    public $reference;
    public $charge;
    public function __construct($user = null, $data = [], $reference = null, $charge = null)
    {
        $this->user = $user;
        $this->data = $data;
        $this->reference = $reference;
        $this->charge = $charge;
    }

    public function queue()
    {
        $transaction = $this->logTransaction(
            $this->user,
            $this->reference,
            $this->charge,
            $this->data
        );
        $this->user->debitAccount($transaction);
        dispatch(new DisbursementJob($transaction));
        return $transaction;
    }

    public function run()
    {
        $transaction = $this->logTransaction(
            $this->user,
            $this->reference,
            $this->charge,
            $this->data,
        );
        $this->user->debitAccount($transaction);

        return $this->payout(
            $transaction,
            $this->data,
            $this->user,
            $this->reference
        );
    }
}
