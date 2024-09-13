<?php

namespace App\Services;

use Exception;
use App\Models\User;
use App\Services\AccountingService;

class AuditCheckService extends AccountingService
{
    /**
     * Disbursement wallet debit check
     * to confirm if balance will go into negative
     * for current processing transaction
     * @param $amount
     * @param User $user
     * @return bool
     */
    public static function walletDebitNegativeCheck($amount, User $user, $parent_transaction): bool
    {
        try {
            $existingWalletCheck = self::existingWalletChecks($user);
            $balanceType = ($parent_transaction)? "locked_balance" : "available_balance";

            $previous_balance = $existingWalletCheck->$balanceType ?? 0;
            $new_balance = $previous_balance - $amount;

            if($new_balance < 0) {
                return true;
            }

            return false;
        } catch (Exception $e) {
            return true;
        }
    }
}
