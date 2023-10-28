<?php

namespace App\Jobs;

use App\Enum\LogType;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class WalletJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    protected Transaction $transaction;
    protected string $action;
    protected User $user;

    public function __construct(Transaction $transaction, User $user, string $action)
    {
        $this->transaction = $transaction;
        $this->action = $action;
        $this->user = $user;
    }

    /**
     * Execute the job.
     *
     * @return bool
     */
    public function handle(): bool
    {
        if ($this->action === LogType::DEBIT) {
            return AccountingService::debitWallet($this->transaction, $this->user);
        } else if ($this->action === LogType::DISBURSEMENT_DEBIT) {
            return AccountingService::completeWalletCharge($this->transaction, $this->user);
        } else if ($this->action === LogType::REVERSE_DEBIT) {
            return AccountingService::reverseDebit($this->transaction, $this->user);
        } else if ($this->action === LogType::REVERSE_SUCCESSFUL) {
            return AccountingService::reverseSuccessful($this->transaction, $this->user);
        } else if ($this->action === LogType::REVERSE_FAILED) {
            return AccountingService::reverseFailed($this->transaction, $this->user);
        }
    }
}
