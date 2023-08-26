<?php

namespace App\Services\PayoutService;

use App\Enum\Channel;
use App\Enum\LogType;
use App\Trait\TransferTrait;
use App\Jobs\DisbursementJob;
use App\Jobs\WalletJob;
use App\Models\User;
use App\Services\PayoutService\Payout;

class PayoutTransfer extends Payout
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
        
        $this->debit($transaction, $this->user);

        DisbursementJob::dispatch($transaction)->onConnection('disbursement')->onQueue('disbursement');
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

        $this->debit($transaction, $this->user);

        return $this->payout(
            $transaction,
            $this->data,
            $this->user,
            $this->reference
        );
    }

    private function debit(object $transaction, User $user)
    {
        $transactionData = [
            "amount" => $transaction->net_amount,
            "walletLogData" => [
                "transaction_id" => $transaction->id,
                "description" => "Disbursement for transaction with reference no : ". $transaction->reference,
                "chanel" => Channel::PAYOUT_SERVICE,
                "transaction_type" => "disbursement"
            ]
        ];
        WalletJob::dispatch($transactionData, $user, LogType::DEBIT)->onConnection('disbursement')->onQueue('disbursement');
    }

}
