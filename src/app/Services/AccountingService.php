<?php

namespace App\Services;

use App\Enum\BalanceTypes;
use App\Enum\WalletActions;
use App\Enum\LogType;
use App\Enum\WalletStatus;
use App\Models\AuditChecks;
use GuzzleHttp\Client;
use App\Models\Tenants\Agent;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletLog;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountingService
{

    /**
     * Collection wallet crediting
     */
    public static function creditWallet(int $amount, User $user, object $walletLogData)
    {
        // Start transaction!
        DB::beginTransaction();
        try{
            $existingWalletCheck = self::existingWalletChecks($user);
            $action = ($existingWalletCheck)? 'update' : 'save';
    
            $creditWallet = ($existingWalletCheck)? $existingWalletCheck : new Wallet;
            $creditWallet->user_id = $user->id;
            $previous_ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE);
            $creditWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE);
            
            //credit available and ledger balance
            $creditWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE) + $amount;
            $creditWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE) + $amount;
            $creditWallet->previous_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            $creditWallet->status = LogType::ACTIVE;
    
            if(!$creditWallet->$action()) return false;
    
            $walletLogData->current_balance = $creditWallet->available_balance;
            $walletLogData->previous_balance = $creditWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $previous_ledger_balance;
            $walletLogData->current_ledger_balance = $creditWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $creditWallet->locked_balance;
            $walletLogData->current_locked_balance = $creditWallet->locked_balance;
            $walletLogData->wallet_id = $creditWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::CREDIT);

            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
    }


    /**
     * Disbursment wallet debiting
     */
    public static function debitWallet(int $amount, User $user, object $walletLogData)
    {

        // Start transaction!
        DB::beginTransaction();
        try{
            $existingWalletCheck = self::existingWalletChecks($user);
            $action = ($existingWalletCheck)? 'update' : 'save';
    
            $debitWallet = ($existingWalletCheck)? $existingWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $debitWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE);
    
            //deduct amount from the available
            $debitWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE) - $amount;
            $debitWallet->previous_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            //credit locked balance
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) + $amount;
            $debitWallet->status = LogType::ACTIVE;
            if(!$debitWallet->$action()) return false;
    
            $walletLogData->current_balance = $debitWallet->available_balance;
            $walletLogData->previous_balance = $debitWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->current_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE);
            $walletLogData->current_locked_balance = $debitWallet->locked_balance;
            $walletLogData->wallet_id = $debitWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::DEBIT);
    
            $actionsTaken = [WalletActions::DEBIT_AVAILABLE_BALANCE, WalletActions::CREDIT_LOCKED_BALANCE];
            self::auditCheckLog($walletLogData, $actionsTaken);
            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
    }

    /**
     * Disbursment wallet debit second Leg
     * After getting a successful response from disbursment provider
     */

     public static function chargeWallet(int $amount, User $user, object $walletLogData)
     {
        // Start transaction!
        DB::beginTransaction();

        try{
            $existingWalletCheck = self::existingWalletChecks($user);
            $action = ($existingWalletCheck)? 'update' : 'save';
    
            $debitWallet =($existingWalletCheck)? $existingWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $debitWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            $debitWallet->previous_balance = $user->balance(BalanceTypes::PREVIOUS_BALANCE);  
    
            //deduct amount from the ledger and locked balance
            $debitWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE) - $amount;
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) - $amount;
    
            $debitWallet->status = LogType::ACTIVE;
            if(!$debitWallet->$action()) return false;
    
            $walletLogData->current_balance = $debitWallet->available_balance;
            $walletLogData->previous_balance = $debitWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->current_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE);
            $walletLogData->current_locked_balance = $debitWallet->locked_balance;
            $walletLogData->wallet_id = $debitWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::DEBIT);
    
            $actionsTaken = [WalletActions::DEBIT_LOCKED_BALANCE, WalletActions::DEBIT_LEDGER_BALANCE ];
            self::auditCheckLog($walletLogData, $actionsTaken);
    
            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }

     }

     /**
      * Audit check Log
      * Log record for audit check
      */

      private static function auditCheckLog(object $walletLogData, array $actionsTaken )
      {
        foreach($actionsTaken as $action)
        {
            $saveAuditCheckLog = new AuditChecks; 
            $saveAuditCheckLog->transaction_id = $walletLogData->transaction_id;
            $saveAuditCheckLog->action = $action;
            $saveAuditCheckLog->save();
        }
        return true;
      }

      /**
       * Audit check for Payout/Disbursments/Wallet Transfer
       */
      public static function auditCheck(int $transactionId, array $actions)
      {
        $existingAuditLog = AuditChecks::where('transaction_id', $transactionId)->whereIn('action', $actions)->first();
        if(!$existingAuditLog) return false;

        //checks
        if($existingAuditLog->debit_available_balance && $existingAuditLog->credit_locked_balance) return true;

        return false;
      }

     /**
      * Wallet Log record
      */
     private static function walletLog(int $amount, User $user, object $walletLogData, string $logType)
     {
        $walletLog = new WalletLog;
        $walletLog->user_id = $user->id;
        $walletLog->transaction_id = $walletLogData->transaction_id;
        $walletLog->current_balance = $walletLogData->current_balance;
        $walletLog->amount = $amount;
        $walletLog->previous_balance = ($walletLogData->previous_balance)? $walletLogData->previous_balance : 0;
        $walletLog->description = $walletLogData->description;
        $walletLog->type = $logType;
        $walletLog->chanel = $walletLogData->chanel;
        $walletLog->wallet_id = $walletLogData->wallet_id;
        $walletLog->transaction_type = $walletLogData->transaction_type;
        $walletLog->previous_ledger_balance = ($walletLogData->previous_ledger_balance)? $walletLogData->previous_ledger_balance : 0;
        $walletLog->current_ledger_balance = ($walletLogData->current_ledger_balance)? $walletLogData->current_ledger_balance : 0;
        $walletLog->previous_locked_balance = ($walletLogData->previous_locked_balance)? $walletLogData->previous_locked_balance : 0;
        $walletLog->current_locked_balance = ($walletLogData->current_locked_balance)? $walletLogData->current_locked_balance : 0;
        $walletLog->status = $walletLogData->status;
        $walletLog->balance_type = $logType;

        if(!$walletLog->save()) return false;

        return true;
     }


     /**
      * Wallet 2 Wallet Transfer
      * debitSender
      */
      public static function debitSender(int $amount, User $user, object $walletLogData)
      {
        // Start transaction!
        DB::beginTransaction();

        try{
            $existingWalletCheck = self::existingWalletChecks($user);
            $action = ($existingWalletCheck)? 'update' : 'save';
    
            $debitWallet = ($existingWalletCheck)? $existingWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $previousLedgerBalance = $user->balance(BalanceTypes::LEDGER_BALANCE);
    
            //deduct amount from the available
            $debitWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE) - $amount;
            $debitWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE);
            $debitWallet->previous_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            //credit locked balance
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) + $amount;
            $debitWallet->status = LogType::ACTIVE;
            if(!$debitWallet->$action()) return false;
    
            //Sender Wallet Log
            $walletLogData->current_balance = $debitWallet->available_balance;
            $walletLogData->previous_balance = $debitWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $previousLedgerBalance;
            $walletLogData->current_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $debitWallet->locked_balance;
            $walletLogData->current_locked_balance = $debitWallet->locked_balance;
            $walletLogData->wallet_id = $debitWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::DEBIT);

            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
      }

      /**
       * Wallet 2 Wallet Transfer
       * credit Beneficiary
       */
      public static function creditBeneficiary(int $amount, User $user, User $beneficiaryUser,object $walletLogData)
      {
        // Start transaction!
        DB::beginTransaction();

        try{
            //Sender Wallet
            $existingSenderWalletCheck = self::existingWalletChecks($user);
            $action = ($existingSenderWalletCheck)? 'update' : 'save';
            //debit senders wallet locked and ledger balance
            $debitWallet = ($existingSenderWalletCheck)? $existingSenderWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $previousLedgerBalance = $user->balance(BalanceTypes::LEDGER_BALANCE);
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) - $amount;        
            $debitWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE) - $amount;        
            if(!$debitWallet->$action()) return false;

            //Beneficiary Wallet
            $existingBeneficiaryWalletCheck = self::existingWalletChecks($beneficiaryUser);
            $action = ($existingBeneficiaryWalletCheck)? 'update' : 'save';

            $creditWallet = ($existingBeneficiaryWalletCheck)? $existingBeneficiaryWalletCheck : new Wallet;
            $creditWallet->user_id = $beneficiaryUser->id;
            $beneficiaryPreviousLedgerBalance = $beneficiaryUser->balance(BalanceTypes::LEDGER_BALANCE);
            $creditWallet->locked_balance = $beneficiaryUser->balance(BalanceTypes::LOCKED_BALANCE);
            
            //credit available and ledger balance of beneficiary
            $creditWallet->available_balance = $beneficiaryUser->balance(BalanceTypes::AVAILABLE_BALANCE) + $amount;
            $creditWallet->ledger_balance = $beneficiaryUser->balance(BalanceTypes::LEDGER_BALANCE) + $amount;
            $creditWallet->previous_balance = $beneficiaryUser->balance(BalanceTypes::AVAILABLE_BALANCE);
            $creditWallet->status = LogType::ACTIVE;

            if(!$creditWallet->$action()) return false;

            //Sender Wallet Log
            $walletLogData->current_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            $walletLogData->previous_balance = $debitWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $previousLedgerBalance;
            $walletLogData->current_ledger_balance = $debitWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $debitWallet->locked_balance;
            $walletLogData->current_locked_balance = $debitWallet->locked_balance;
            $walletLogData->wallet_id = $debitWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::DEBIT);

            //Beneficiary Wallet Log
            $walletLogData->current_balance = $creditWallet->available_balance;
            $walletLogData->previous_balance = $creditWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $beneficiaryPreviousLedgerBalance;
            $walletLogData->current_ledger_balance = $creditWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $creditWallet->locked_balance;
            $walletLogData->current_locked_balance = $creditWallet->locked_balance;
            $walletLogData->wallet_id = $creditWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $beneficiaryUser, $walletLogData, LogType::CREDIT);

            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
      }

       /**
        * Wallet 2 Wallet Transfer
        * Reverse wallet transfer back to sender
        */

      public static function reverseWalletTransfer(int $amount, User $user, object $walletLogData)
      {
        // Start transaction!
        DB::beginTransaction();

        try{
            //Sender Wallet
            $existingSenderWalletCheck = self::existingWalletChecks($user);
            $action = ($existingSenderWalletCheck)? 'update' : 'save';
            //debit senders wallet locked balance
            $debitWallet = ($existingSenderWalletCheck)? $existingSenderWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $previousLedgerBalance = $user->balance(BalanceTypes::LEDGER_BALANCE);
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) - $amount;        
            if(!$debitWallet->$action()) return false;


            $creditWallet = ($existingSenderWalletCheck)? $existingSenderWalletCheck : new Wallet;
            $creditWallet->user_id = $user->id;
            
            //credit available and ledger balance of sender
            $creditWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE) + $amount;
            $creditWallet->ledger_balance = $user->balance(BalanceTypes::LEDGER_BALANCE) + $amount;
            $creditWallet->previous_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            $creditWallet->status = LogType::ACTIVE;

            if(!$creditWallet->$action()) return false;

            //Sender Wallet Log
            $walletLogData->current_balance = $creditWallet->available_balance;
            $walletLogData->previous_balance = $creditWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $previousLedgerBalance;
            $walletLogData->current_ledger_balance = $creditWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $creditWallet->locked_balance;
            $walletLogData->current_locked_balance = $creditWallet->locked_balance;
            $walletLogData->wallet_id = $creditWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::CREDIT);

            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
      }

      /**
       * Disbursment wallet debiting
       * Reverse failed transaction
       */
      public static function reverseWalletDebit(int $amount, User $user, object $walletLogData)
      {
        // Start transaction!
        DB::beginTransaction();

        try{
            //Sender Wallet
            $existingSenderWalletCheck = self::existingWalletChecks($user);
            $action = ($existingSenderWalletCheck)? 'update' : 'save';
            //debit wallet locked balance
            $debitWallet = ($existingSenderWalletCheck)? $existingSenderWalletCheck : new Wallet;
            $debitWallet->user_id = $user->id;
            $previousLedgerBalance = $user->balance(BalanceTypes::LEDGER_BALANCE);
            $debitWallet->locked_balance = $user->balance(BalanceTypes::LOCKED_BALANCE) - $amount;        
            if(!$debitWallet->$action()) return false;


            $creditWallet = ($existingSenderWalletCheck)? $existingSenderWalletCheck : new Wallet;
            $creditWallet->user_id = $user->id;
            
            //credit available  balance of sender
            $creditWallet->available_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE) + $amount;
            $creditWallet->previous_balance = $user->balance(BalanceTypes::AVAILABLE_BALANCE);
            $creditWallet->status = LogType::ACTIVE;

            if(!$creditWallet->$action()) return false;

            //Sender Wallet Log
            $walletLogData->current_balance = $creditWallet->available_balance;
            $walletLogData->previous_balance = $creditWallet->previous_balance;
            $walletLogData->previous_ledger_balance = $previousLedgerBalance;
            $walletLogData->current_ledger_balance = $creditWallet->ledger_balance;
            $walletLogData->previous_locked_balance = $creditWallet->locked_balance;
            $walletLogData->current_locked_balance = $creditWallet->locked_balance;
            $walletLogData->wallet_id = $creditWallet->id;
            $walletLogData->status = LogType::ACTIVE;
            self::walletLog($amount, $user, $walletLogData, LogType::CREDIT);

            $actionsTaken =  [WalletActions::DEBIT_LOCKED_BALANCE, WalletActions::CREDIT_AVAILABLE_BALANCE];
            self::auditCheckLog($walletLogData, $actionsTaken);

            DB::commit();
            return true;
        }catch(Exception $e)
        {
            DB::rollBack();
            return false;
        }
      }

      private static function existingWalletChecks(User $user)
      {
        $existingWalletCheck = Wallet::where(['user_id'=>$user->id, 'status'=> WalletStatus::ACTIVE])->lockForUpdate()->first();
        return $existingWalletCheck;
      }

}