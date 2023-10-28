<?php

namespace App\Enum;

enum WalletActions : string
{
    const DEBIT_LOCKED_BALANCE = "debit_locked_balance";
    const CREDIT_AVAILABLE_BALANCE = "credit_available_balance";
    const DEBIT_AVAILABLE_BALANCE = "debit_available_balance";
    const CREDIT_LOCKED_BALANCE = "credit_locked_balance";
    const DEBIT_LEDGER_BALANCE = "debit_ledger_balance";
    const CREDIT_LEDGER_BALANCE = "credit_ledger_balance";
}




