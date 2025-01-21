<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Enum\BalanceTypes;
use App\Enum\Channel;
use App\Enum\LogType;
use App\Enum\Status;
use Laravel\Passport\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function checkAccount($net_amount, $balance_type = BalanceTypes::AVAILABLE_BALANCE)
    {
        return ($this->balance($balance_type) >= $net_amount);
    }


    public function debitAccount($transaction)
    {
        $description = 'Payout for transaction with reference no : ' . $transaction->reference;
        $this->log($transaction, $description, LogType::DEBIT);
        $this->wallet = $this->wallet - $transaction->net_amount;
        $this->save();
        return $this;
    }

    public function creditAccount($transaction)
    {
        $description = 'Deposit for transaction with reference no : ' . $transaction->reference;
        $this->log($transaction, $description,  LogType::CREDIT);
        $this->wallet = $this->wallet + $transaction->net_amount;
        $this->save();
        return $this;
    }

    public function reverseAccount($transaction)
    {
        $description = 'Reversal for transaction with reference no : ' . $transaction->reference;
        $this->log($transaction, $description,  LogType::CREDIT);
        $this->wallet = $this->wallet + ($transaction->net_amount);
        $this->save();
        $transaction->is_reversed = true;
        $transaction->save();
        return $this;
    }

    public function log($transaction, $description, $type)
    {
        $log = new WalletLog();
        $log->transaction_id = $transaction->id;
        $log->transaction_reference= $transaction->reference;
        $log->transaction_source = 'payout';
        $log->user_id = $this->id;
        $log->amount = $transaction->net_amount; //this is the total amount i.e actual amount gain commission
        $log->description = $description;
        $log->previous_bal = $this->wallet;
        $log->current_bal = $type == LogType::DEBIT ? $this->wallet - $transaction->net_amount :  $this->wallet + $transaction->net_amount;
        $log->type = $type;
        $log->chanel =  $transaction->chanel;
        $log->save();

        return $log;
    }

    public function balance(string $balanceType)
    {
        return $this->hasOne(Wallet::class)->where("status", Status::ACTIVE)->value($balanceType) ?? 0;
    }

    public function getKyc($user_id)
    {
        $status = Status::ACTIVE_INT;
        return KycRequest::where(['user_id' => $user_id, 'status' => $status])->latest()->first();
    }

    public function kycRequests(): HasMany
    {
        return $this->hasMany(KycRequest::class);
    }
}
