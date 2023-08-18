<?php

namespace App\Services\Fincra;


use App\Enum\TransactionStatus;
use App\Enum\WalletActions;
use App\Services\AccountingService;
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
        if ($transaction->status == 'approved') return $transaction;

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
