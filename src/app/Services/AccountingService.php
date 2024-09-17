<?php

namespace App\Services;

use App\Enum\Status;
use App\Enum\WalletActions;
use App\Enum\LogType;
use App\Enum\WalletStatus;
use App\Models\AuditChecks;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletLog;
use Exception;
use Illuminate\Support\Facades\DB;

class AccountingService
{
    /**
     * Disbursement wallet debiting
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function debitWallet(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken = [WalletActions::DEBIT_AVAILABLE_BALANCE, WalletActions::CREDIT_LOCKED_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_locked = $existingWalletCheck->locked_balance ?? 0;
            $ledger = $existingWalletCheck->ledger_balance ?? 0;
            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $new_locked = $previous_locked + $amount;
            $new_available = $previous_available - $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->available_balance = $new_available;
            $existingWalletCheck->previous_balance = $previous_available;
            $existingWalletCheck->locked_balance = $new_locked;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::DEBIT_AVAILABLE_BALANCE) {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $previous_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $new_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::CREDIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    /**
     * Complete the wallet activity upon successful response from processor
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function completeWalletCharge(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken = [WalletActions::DEBIT_LOCKED_BALANCE, WalletActions::DEBIT_LEDGER_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_locked = $existingWalletCheck->locked_balance ?? 0;
            $previous_ledger = $existingWalletCheck->ledger_balance ?? 0;
            $available = $existingWalletCheck->available_balance ?? 0;
            $new_locked = $previous_locked - $amount;
            $new_ledger = $previous_ledger - $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->ledger_balance = $new_ledger;
            $existingWalletCheck->locked_balance = $new_locked;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::DEBIT_LOCKED_BALANCE) {
                    $logData = [
                        "previous_balance" => $available,
                        "current_balance" => $available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $previous_ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $available,
                        "current_balance" => $available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $new_ledger,
                        "previous_locked_balance" => $new_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    /**
     * Complete initial credit, this is used specifically for settlement
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function completeInitialCredit(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken = [WalletActions::DEBIT_LOCKED_BALANCE, WalletActions::CREDIT_AVAILABLE_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_locked = $existingWalletCheck->locked_balance ?? 0;
            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $ledger = $existingWalletCheck->ledger_balance ?? 0;
            $new_locked = $previous_locked - $amount;
            $new_available = $previous_available + $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->available_balance = $new_available;
            $existingWalletCheck->previous_balance = $previous_available;
            $existingWalletCheck->locked_balance = $new_locked;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::DEBIT_LOCKED_BALANCE) {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $previous_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $new_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::CREDIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    /**
     * Reverse wallet activity upon failed response
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function reverseDebit(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken =  [WalletActions::DEBIT_LOCKED_BALANCE, WalletActions::CREDIT_AVAILABLE_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_locked = $existingWalletCheck->locked_balance ?? 0;
            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $ledger = $existingWalletCheck->ledger_balance ?? 0;
            $new_locked = $previous_locked - $amount;
            $new_available = $previous_available + $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->locked_balance = $new_locked;
            $existingWalletCheck->previous_balance = $previous_available;
            $existingWalletCheck->available_balance = $new_available;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::DEBIT_LOCKED_BALANCE) {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $previous_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $ledger,
                        "current_ledger" => $ledger,
                        "previous_locked_balance" => $new_locked,
                        "current_locked" => $new_locked,
                        "balance_type" => $value,
                        "type" => LogType::CREDIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    /**
     * Audit check Log record for audit check
     * @param object $walletLogData
     * @param array $actionsTaken
     * @return void
     */
    private static function auditCheckLog(object $walletLogData, array $actionsTaken): void
    {
        foreach ($actionsTaken as $action) {
            $saveAuditCheckLog = new AuditChecks;
            $saveAuditCheckLog->transaction_id = $walletLogData->transaction_id;
            $saveAuditCheckLog->action = $action;
            $saveAuditCheckLog->save();
        }
    }

    /**
     * Audit check for Payout/Disbursements/Wallet Transfer
     * @param int $transactionId
     * @param array $actions
     * @return bool
     */
    public static function auditCheck(int $transactionId, array $actions): bool
    {
        $existingAuditLog = AuditChecks::where('transaction_id', $transactionId)->whereIn('action', $actions)->first();
        if (!$existingAuditLog) return false;

        return true;
    }

    /**
     * Wallet Log record
     * @param User $user
     * @param Transaction $transaction
     * @param Wallet $wallet
     * @param array $data
     * @return WalletLog
     */
    private static function walletLog(User $user, Transaction $transaction, Wallet $wallet, array $data): WalletLog
    {
        $walletLog = new WalletLog;
        $walletLog->user_id = $user->id;
        $walletLog->transaction_id = $transaction->id;
        $walletLog->current_balance = $data['current_balance'];
        $walletLog->amount = $transaction->net_amount;
        $walletLog->previous_balance = $data['previous_balance'];
        $walletLog->description = "{$data['type']} Disbursement for transaction with reference : {$transaction->reference}";
        $walletLog->type = $data['type'];
        $walletLog->chanel = $transaction->channel;
        $walletLog->wallet_id = $wallet->id;
        $walletLog->balance_type = $data['balance_type'];
        $walletLog->transaction_type = $transaction->transaction_type;
        $walletLog->previous_ledger_balance = $data['previous_ledger_balance'];
        $walletLog->current_ledger_balance = $data['current_ledger'];
        $walletLog->previous_locked_balance = $data['previous_locked_balance'];
        $walletLog->current_locked_balance = $data['current_locked'];
        $walletLog->status = Status::SUCCESSFUL;
        $walletLog->save();

        return $walletLog;
    }

    /**
     * @param User $user
     * @return mixed
     */
    protected static function existingWalletChecks(User $user): mixed
    {
        return Wallet::where(['user_id' => $user->id, 'status' => WalletStatus::ACTIVE])->lockForUpdate()->first();
    }


            /**
     * Reverse successful(on sarepay) transaction that was failed on processor end
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function reverseSuccessful(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken =  [WalletActions::CREDIT_LEDGER_BALANCE, WalletActions::CREDIT_AVAILABLE_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_ledger = $existingWalletCheck->ledger_balance ?? 0;
            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $previous_locked = $current_locked= $existingWalletCheck->locked_balance ?? 0;
            $new_ledger = $previous_ledger + $amount;
            $new_available = $previous_available + $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->ledger_balance = $new_ledger;
            $existingWalletCheck->previous_balance = $previous_available;
            $existingWalletCheck->available_balance = $new_available;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::CREDIT_LEDGER_BALANCE) {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $new_ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $current_locked,
                        "balance_type" => $value,
                        "type" => LogType::CREDIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $new_ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $current_locked,
                        "balance_type" => $value,
                        "type" => LogType::CREDIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }


    /**
     * Reverse failed(on sarepay) transaction that was successful on processor end
     * @param Transaction $transaction
     * @param User $user
     * @return bool
     */
    public static function reverseFailed(Transaction $transaction, User $user): bool
    {
        $amount = $transaction->net_amount;
        // Start transaction!
        DB::beginTransaction();
        try {
            $actionsTaken =  [WalletActions::DEBIT_AVAILABLE_BALANCE, WalletActions::DEBIT_LEDGER_BALANCE];
            $existingWalletCheck = self::existingWalletChecks($user);

            $previous_ledger = $existingWalletCheck->ledger_balance ?? 0;
            $previous_available = $existingWalletCheck->available_balance ?? 0;
            $previous_locked = $current_locked= $existingWalletCheck->locked_balance ?? 0;
            $new_ledger = $previous_ledger - $amount;
            $new_available = $previous_available - $amount;

            // Update wallet
            $existingWalletCheck->user_id = $user->id;
            $existingWalletCheck->ledger_balance = $new_ledger;
            $existingWalletCheck->previous_balance = $previous_available;
            $existingWalletCheck->available_balance = $new_available;
            if (!$existingWalletCheck->save()) return false;

            foreach ($actionsTaken as $value) {
                if ($value === WalletActions::DEBIT_AVAILABLE_BALANCE) {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $new_ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $current_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                } else {
                    $logData = [
                        "previous_balance" => $previous_available,
                        "current_balance" => $new_available,
                        "previous_ledger_balance" => $previous_ledger,
                        "current_ledger" => $new_ledger,
                        "previous_locked_balance" => $previous_locked,
                        "current_locked" => $current_locked,
                        "balance_type" => $value,
                        "type" => LogType::DEBIT
                    ];
                }
                $walletLogData = self::walletLog($user, $transaction, $existingWalletCheck, $logData);
            }

            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            return false;
        }
    }

}
