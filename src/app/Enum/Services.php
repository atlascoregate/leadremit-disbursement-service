<?php

namespace App\Enum;

class Services
{
    const ACCOUNT = 'ACCOUNT';
    const CHECKOUT = 'CHECKOUT';
    const PAYOUT = 'PAYOUT';

    static $services = [
        self::ACCOUNT,
        self::CHECKOUT,
        self::PAYOUT
    ];
}
