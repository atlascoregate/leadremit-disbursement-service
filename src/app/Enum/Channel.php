<?php

namespace App\Enum;

class Channel
{
    const VFD = 'vfd';
    const MPGS = 'mpgs';
    const FINCRA = 'fincra';
    const PAYSTACK = 'paystack';
    const CORAL_PAY = 'coral_pay';

    static $chanels = [
        self::VFD,
        self::MPGS,
        self::FINCRA,
        self::PAYSTACK,
        self::CORAL_PAY,
    ];
}
