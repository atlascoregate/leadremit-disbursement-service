<?php

namespace App\Enum;

class Channel
{
    const VFD = 'vfd';
    const MPGS = 'mpgs';
    const FINCRA = 'fincra';
    const PAYSTACK = 'paystack';
    const CORAL_PAY = 'coral_pay';
    const PAYOUT_SERVICE = 'payout_service';

    public static array $disbursementServiceChannels = [
        "Vfd", "Gtb", "Nibss", "Access"
    ];


    static $chanels = [
        self::VFD,
        self::MPGS,
        self::FINCRA,
        self::PAYSTACK,
        self::CORAL_PAY,
        self::PAYOUT_SERVICE,
    ];
}
