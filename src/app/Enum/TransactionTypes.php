<?php

namespace App\Enum;

class TransactionTypes
{
    const DEPOSIT = 'DEPOSIT';
    const PAYOUT = 'PAYOUT';
    const KYC = 'KYC';
    const WALLET = 'WALLET';
    const COLLECTION = "Collection";
    const DISBURSEMENT = "Disbursement";
    const VIRTUAL_ACCOUNT = "Virtual Account";
    const TRANSFER = "Transfer";
    const USSD = "USSD";
    const QR = "QR";
    const CARD_PROCESSING_POS = "Card Processing POS";
    const CARD_PROCESSING_WEB = "Card Processing WEB";
    const SETTLEMENT = "Settlement";


    public static array $disbursements = [
        self::TRANSFER
    ];

    public static array $collections = [
        self::VIRTUAL_ACCOUNT, self::USSD, self::CARD_PROCESSING_WEB, self::CARD_PROCESSING_POS
    ];

    public static array $parentTransactionTypes = [
        self::VIRTUAL_ACCOUNT
    ];

    public static function types()
    {
        $types = [
            'DEPOSIT',
            'PAYOUT',
            'KYC',
        ];
        return $types;
    }

}
