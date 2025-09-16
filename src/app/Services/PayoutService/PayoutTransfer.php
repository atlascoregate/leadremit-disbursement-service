<?php

namespace App\Services\PayoutService;

use App\Enum\Channel;
use App\Enum\LogType;
use App\Enum\Status;
use App\Enum\TransactionTypes;
use App\Jobs\DisbursementJob;
use App\Jobs\WalletJob;
use App\Mail\SarepayDisbursementReceipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PayoutService\Payout;
use App\Services\AccountingService;
use App\Services\SigmaService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class PayoutTransfer extends Payout
{
    public $user;
    public $data;
    public $reference;
    public $charge;
    public $parent_transaction;
    public function __construct($user = null, $data = [], $reference = null, $charge = null, $parent_transaction = false)
    {
        $this->user = $user;
        $this->data = $data;
        $this->reference = $reference;
        $this->charge = $charge;
        $this->parent_transaction = $parent_transaction;
    }

    public function queue()
    {
        $transaction = $this->logTransaction(
            $this->user,
            $this->reference,
            $this->charge,
            $this->data,
            $this->parent_transaction
        );

        if (is_null($this->parent_transaction)) {
            $this->debit($transaction, $this->user);
        }

        $fraud_check = (new SigmaService())->monitorTransaction($this->data, $this->reference, $transaction->created_at);
        Log::info("transaction is_flagged?::: " . $transaction->is_flagged);
        DisbursementJob::dispatch($transaction)->onConnection('disbursement')->onQueue('disbursement');

        if ($transaction->status == Status::SUCCESSFUL)  $this->notifyMerchant($transaction);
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

        if (!$this->ignoreInitialCharge) {
            $this->debit($transaction, $this->user);
        }

        return $this->payout(
            $transaction,
            $this->data,
            $this->user,
            $this->reference
        );
    }

    private function debit(Transaction $transaction, User $user): void
    {
        //debit account immediately to cater for initial wallet balance checks
        AccountingService::debitWallet($transaction, $user);
        // WalletJob::dispatch($transaction, $user, LogType::DEBIT)->onConnection('disbursement')->onQueue('disbursement');
    }

    private function notifyMerchant(Transaction $transaction)
    {
        $users = User::where('parent_id', $transaction->user->id)->latest()->pluck('email');
        $users[] = $transaction->user->email;
        try {
            Mail::to($users)->send(new SarepayDisbursementReceipt($transaction));
        } catch (Throwable $th) {
            Log::error("Error sending payment receipt mail for transaction with reference " . $transaction->reference . " with error: " . $th->getMessage());
        }
    }
}
