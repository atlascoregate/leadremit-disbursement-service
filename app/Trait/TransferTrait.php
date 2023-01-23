<?php


namespace App\Trait;

use App\Models\User;
use App\Enum\TransactionStatus;
use App\Exceptions\ApiException;

trait TransferTrait
{
    public function invalidRecipientHandler($transaction)
    {
        $user = User::find($transaction->user_id);
        $transaction->status = TransactionStatus::FAILED;
        $transaction->comment = 'Account Not Found';
        $transaction->is_processed = true;
        $transaction->save();
        $user->reverseAccount($transaction);
        throw new ApiException($transaction->comment);
        return $transaction;
    }

}
