<?php

namespace App\Enum;

enum LogType : string
{
    const CREDIT = 'CREDIT';
    const DEBIT = 'DEBIT';
    const WALLET_TRANSFER_CREDIT_BENEFICIARY = 'creditBeneficiary';
    const WALLET_TRANSFER_DEBIT_SENDER = 'debitSender';
    const WALLET_TRANSFER_REVERSE = 'reverseWalletTransfer';
    const DISBURSEMENT_DEBIT = 'disbursementDebit';
    const REVERSE_DEBIT = 'reverseDebit';
    const ACTIVE = 'Active';
    const REVERSE_SUCCESSFUL= 'reverseSuccessful';
    const REVERSE_FAILED= 'reverseFailed';

}
