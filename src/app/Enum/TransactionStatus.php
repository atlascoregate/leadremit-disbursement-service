<?php

namespace App\Enum;

enum TransactionStatus : string
{
    const PENDING = 'pending';
    const SUCCESSFUL = 'approved';
    const FAILED = 'rejected';
    const SUCCESS = 'Success';
    const COMPLETED = 'Successful';
}
