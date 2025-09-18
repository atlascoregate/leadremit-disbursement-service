<?php

namespace App\Enum;

enum TransactionStatus : string
{
    const PENDING = 'Pending';
    const SUCCESSFUL = 'Successful';
    const FAILED = 'Failed';
    const SUCCESS = 'Success';
    const COMPLETED = 'Successful';
    const PROCESSING = "Processing";
    const FLAGGED = "Flagged";
}
