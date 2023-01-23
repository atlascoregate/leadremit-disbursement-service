<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WalletLog;

class WalletController extends Controller
{
    public function all()
    {
        $user = $this->getUser();
        $data = WalletLog::where('user_id', $user->id)->orderBy('created_at', 'desc')
            ->paginate(env('PAGINATE', 100));
        return $this->successResponder($data);
    }
}
