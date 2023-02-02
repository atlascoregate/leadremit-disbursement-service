<?php

namespace App\Models;

use App\Enum\TransactionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $table = 'payouts';
    
    public static function logTransaction($data)
    {
        $log = new Transaction();
        $log->reference = $data['reference'] ?? null;
        $log->trx = $data['trx'] ?? time().rand(1,100);
        $log->user_id = $data['user_id'] ?? 5;
        $log->amount = $data['amount'] ?? 0;
        $log->net_amount = $data['net_amount'] ?? 0;
        $log->charge = $data['charge'] ?? 0;
        $log->chanel_charge = $data['chanel_charge'] ?? 0;
        $log->status = $data['status'] ?? null;
        $log->rate = $data['rate'] ?? 0;
        $log->recipient_name = $data['recipient_name'] ?? null;
        $log->recipient_bank_code = $data['recipient_bank_code'] ?? null;
        $log->recipient_account_number = $data['recipient_account_number'] ?? null;
        $log->chanel = $data['chanel'] ?? null;
        $log->chanel_reference = $data['chanel_reference'] ?? null;
        $log->chanel_comment = $data['chanel_comment'] ?? null;
        $log->customer_reference = $data['customer_reference'] ?? null;
        $log->narration = $data['narration'] ?? null;
        $log->comment = $data['comment'] ?? null;
        $log->session_id = $data['session_id'] ?? null;
        $log->enable_webhook = $data['enable_webhook'] ?? false;
        $log->callback_sent_at = date('Y-m-d H:i:s');
        $log->save();
        return $log;
    }

    public static function getByReference($reference){
        $transaction = self::where('reference',$reference)->first();
        return $transaction;
    }



    public function user(){
        return $this->belongsTo(User::class);
    }


    public function cleanResponse()
    {
        $response = [
            'reference' => $this->reference,
            'amount' => $this->amount,
            'net_amount' => $this->net_amount,
            'charge' => $this->charge,
            'status' => $this->status,
            'narration' => $this->narration,
            'comment' => $this->comment,
            'channel_reference' => $this->chanel_reference,
            'recipient_name' => $this->recipient_name,
            'recipient_bank_code' => $this->recipient_bank_code,
            'recipient_account_number' => $this->recipient_account_number,
            'session_id' => $this->session_id
        ];
        return $response;
    }

    public function isFinal()
    {
        return in_array($this->status, [TransactionStatus::FAILED,TransactionStatus::SUCCESSFUL]);
    }
}
