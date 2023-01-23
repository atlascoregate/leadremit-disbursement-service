<?php

namespace App\Services\Fincra;


use App\Enum\TransactionStatus;
use App\Services\Fincra\Fincra;

class FincraTransferProcessor extends Fincra
{
    public $transaction;
    public function __construct($transaction)
    {
        $this->transaction = $transaction;
    }

    public function processQueue()
    {
        $transaction = $this->transaction;
        if ($transaction->is_processed) return $transaction;
        $data = [
            'account_number' => $transaction->recipient_account_number,
            'bank_code' => $transaction->recipient_bank_code,
            'amount' => $transaction->amount
        ];
        return $this->payout(
            $transaction,
            $data,
            $transaction->user,
            $transaction->reference
        );
    }

    public function requery()
    {
        $transaction = $this->transaction;
        $endpoint = $this->constant('base_url') . '/disbursements/payouts/customer-reference/'. $transaction->reference;
        $response = $this->apiGet($endpoint); 
        if ($this->isFailed($response)) {
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::FAILED);
            $transaction->user->reverseAccount($transaction);
        } else if ($this->isSuccessfull($response)) {
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::SUCCESSFUL);
        } 
        return $transaction;
    }
}
