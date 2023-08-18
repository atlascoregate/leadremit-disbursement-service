<?php

namespace App\Jobs;

use App\Enum\LogType;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class WalletJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    protected $transaction;
    protected $action;
    protected $user;
    protected $beneficiaryUser;

    public function __construct($transaction, User $user, $action, User $beneficiaryUser = null)
    {
        $this->transaction = $transaction;
        $this->action = $action;
        $this->user = $user;
        $this->beneficiaryUser = $beneficiaryUser;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $transaction = json_decode(json_encode($this->transaction)); //this takes care of nested array
        $action = $this->action;
        if($action == LogType::DEBIT) 
        {
            return AccountingService::debitWallet($transaction->amount, $this->user, $transaction->walletLogData);
        }
        if($action == LogType::DISBURSEMENT_DEBIT)
        {
            return AccountingService::chargeWallet($transaction->amount, $this->user, $transaction->walletLogData);
        }

        if($action == LogType::REVERSE_DEBIT)
        {
            return AccountingService::reverseWalletDebit($transaction->amount, $this->user, $transaction->walletLogData);
        }

    }
}
