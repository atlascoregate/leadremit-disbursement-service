<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PayoutService\PayoutTrait;
use App\Services\PayoutService\PayoutAccount;


class AdminChannelController extends Controller
{
    use PayoutTrait;


    public function __construct()
    {
        $this->middleware('transactions.delay:1,1')->only('disburseQueue');
    }

    public function getAdminChannelBalances()
    {
        $balances = (new PayoutAccount())->getChannelBalances();
        return $this->successResponder($balances);
    }

    
}
