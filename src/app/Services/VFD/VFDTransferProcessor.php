<?php

namespace App\Services\VFD;

use App\Models\User;
use App\Models\Transaction;
use App\Enum\TransactionStatus;
use App\Enum\WalletActions;
use App\Services\AccountingService;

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

        //Audit check before sending to processor
        $auditCheck = AccountingService::auditCheck($transaction->id, [WalletActions::DEBIT_AVAILABLE_BALANCE, WalletActions::CREDIT_LOCKED_BALANCE]);
        if(!$auditCheck) return false;

        
        $recipientData = json_decode($transaction->recipient);
        $data = [
            'account_number' => $recipientData->recipient_account_number,
            'bank_code' => $recipientData->recipient_bank_code,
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
