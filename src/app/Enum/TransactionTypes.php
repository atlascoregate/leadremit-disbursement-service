<?php

namespace App\Enum;

enum TransactionTypes : string
{
    const DEPOSIT = 'DEPOSIT';
    const PAYOUT = 'PAYOUT';
    const KYC = 'KYC';
    const TRANSFER = 'TRANSFER';
}
