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
    public static function walletDebitNegativeCheck($amount, User $user): bool
    {
        try {
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $new_available = $previous_available - $amount;

            if($new_available < 0) {
                return true;
            }

            return false;
        } catch (Exception $e) {
            return true;
        }
    }
}
