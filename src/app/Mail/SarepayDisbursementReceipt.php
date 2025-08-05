<?php

namespace App\Mail;

use App\Models\Transaction;
use App\Services\SwitchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SarepayDisbursementReceipt extends Mailable
{
    use Queueable, SerializesModels;

    private Transaction $transaction;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $recipient = json_decode($this->transaction->recipient);
        $recipient = [
            'account_name' => $recipient->recipient_name,
            'account_number' => $recipient->recipient_account_number,
            'bank' => $this->getBankName($recipient->recipient_bank_code),
        ];

        return $this
            ->subject('You just made a payout')
            ->markdown('disbursement-receipt-mail', [
                'transaction' => $this->transaction,
                "recipient" => $recipient
            ]);
    }

    function getBankName($bank_code)
    {
        $banks = SwitchService::getBankList();
        $bankCodeKey =  array_search($bank_code, array_column($banks, 'code'));
        $bankName = $bankCodeKey ? $banks[$bankCodeKey]->name : '';
        return $bankName;
    }
}
