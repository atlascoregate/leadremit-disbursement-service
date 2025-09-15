<?php

namespace App\Enum;

class Status
{
    const ACTIVE = 'Active';
    const PROCESSING = "Processing";
    const PENDING = 'Pending';
    const SUCCESSFUL = "Successful";
    const PERSONAL = "Personal";
    const CORPORATE = "Corporate";
    const WEMA = "Wema";
    const VFD = "Vfd";
    const GTB = "Gtb";
    const NIBSS = "NIBSS";
    const ACCESS = "Access";
    const GLOBUS = "Globus";
    const MAIN = "Main";
    const SUB = "Sub";
    const NGN = "NGN";
    const FAILED = "Failed";
    const DORMANT = "Dormant";
    const INCOMPLETE = "Incomplete";
    const POST_NO_DEBIT = "post_no_debit";
    const DAILY_PAYOUT_LIMIT = "daily_payout_limit";

    const ACTIVE_INT = "1";

    const ONETIME = "Onetime";
    const PERMANENT = "Permanent";
    const REJECTED = "Rejected";
    const APPROVED = "Approved";

    public static array $accountType = [
        self::PERSONAL, self::CORPORATE
    ];

    public static array $channel = [
        self::VFD, self::WEMA
    ];

    public static array $businessType = [
        self::MAIN, self::SUB
    ];

    public static array $currencies = [
        self::NGN
    ];
}
