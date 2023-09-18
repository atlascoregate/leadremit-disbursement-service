<?php

namespace App\Jobs;

use App\Enum\TransactionStatus;
use App\Services\PayoutService\PayoutTrait;
use App\Services\SwitchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RequeryDisbursementServiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $transactions;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($transactions)
    {
        $this->transactions = $transactions;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        foreach ($this->transactions as $transaction) {
            if(!$this->isInFinalState($transaction)){
                SwitchService::requery($transaction);
            }
        }
    }

    /**
     * @param $transaction
     * @return bool
     */
    private function isInFinalState($transaction): bool
    {
        return in_array($transaction->status, [TransactionStatus::FAILED, TransactionStatus::SUCCESSFUL]);
    }
}
