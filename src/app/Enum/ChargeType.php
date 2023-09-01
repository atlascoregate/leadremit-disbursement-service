<?php

namespace App\Enum;

class ChargeType
{
    const FLAT = 'Flat';
    const PERCENTAGE = 'Percentage';

    public static array $types = [
        self::FLAT, self::PERCENTAGE
    ];
}
