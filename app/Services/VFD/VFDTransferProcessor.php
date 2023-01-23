<?php

namespace App\Services\VFD;

use App\Models\User;
use App\Models\Transaction;
use App\Enum\TransactionStatus;

class VFDTransferProcessor extends VFD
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
        $transaction = Transaction::getByReference($this->transaction->reference);
        $endpoint = "{$this->base_url('/wallet2/transactions')}&reference={$this->transaction->reference}";
        $response = $this->apiGet($endpoint);
        if ($this->isFailed($response)) {
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::FAILED);
            $user = User::find($transaction->user_id);
            $user->reverseAccount($transaction);
        } else if ($this->isSuccessful($response)) {
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::SUCCESSFUL);
        }
        return $transaction;
    }
}
