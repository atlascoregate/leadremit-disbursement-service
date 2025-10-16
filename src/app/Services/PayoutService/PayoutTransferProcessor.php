<?php

namespace App\Services\PayoutService;


use App\Enum\TransactionStatus;
use App\Enum\WalletActions;
use App\Exceptions\ApiException;
use App\Models\Transaction;
use App\Services\AccountingService;
use App\Services\PayoutService\Payout;
use App\Services\PayoutService\PayoutTrait;

class PayoutTransferProcessor extends Payout
{
    use PayoutTrait;

    public Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function processQueue()
    {
        $transaction = $this->transaction;
        if ($transaction->status == TransactionStatus::SUCCESSFUL) return $transaction;

        if ($transaction->is_flagged) {
            $transaction->provider_status == "Transaction flagged";
            $transaction->save();
            return $transaction;
        }

        //Audit check before sending to processor
        $auditCheck = AccountingService::auditCheck($transaction->id, [WalletActions::DEBIT_AVAILABLE_BALANCE, WalletActions::CREDIT_LOCKED_BALANCE]);
        if(!$auditCheck) return false;


        $recipientData = json_decode($transaction->recipient);
        $data = [
            'account_number' => $recipientData->recipient_account_number,
            'bank_code' => $recipientData->recipient_bank_code,
            'amount' => $transaction->amount,
            'narration' => $recipientData->narration,
            'customer_name' => $recipientData->customer_name,
        ];
        return $this->payout(
            $transaction,
            $data,
            $transaction->user,
            $transaction->reference
        );
    }

    /**
     * @return Transaction|mixed
     * @throws ApiException
     */
    public function requery(): mixed
    {
        $transaction = $this->transaction;
        $payload = [
            'reference' => $transaction->reference,
            'channel' => $transaction->channel
        ];
        $endpoint = $this->constant('base_url') . '/transfers/verify';
        $response = $this->apiPost($endpoint, $payload);

        if (isset($response->status) && ($response->status == 'Pending' || $response->status == 'pending')) {
            $transaction->status = TransactionStatus::PENDING;
            $transaction->meta = json_encode($response);
            $transaction->save();
        }   else if ($this->isFailed($response)) {
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::FAILED);
            $this->reverseDebit($transaction, $transaction->user);
        } else if ($this->isSuccessfull($response)) {
            $this->completeDebit($transaction, $transaction->user);
            $transaction = $this->updateTransactionStatus($transaction, $response, TransactionStatus::SUCCESSFUL);
        }
        return $transaction;
    }
}
