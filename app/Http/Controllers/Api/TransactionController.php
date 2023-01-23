<?php

namespace App\Http\Controllers\Api;

use App\Models\Transaction;
use App\Http\Controllers\Controller;

class TransactionController extends Controller
{
    public function all()
    {
        $user = $this->getUser();
        $data = Transaction::where('user_id', $user->id)->orderBy('created_at', 'desc')
            ->select([
                "id",
                "trx",
                "reference",
                "chanel_reference",
                "amount",
                "net_amount",
                "charge",
                "status",
                "session_id",
                "is_processed",
                "comment",
                "narration",
                "created_at",
                "updated_at"
            ])
            ->paginate(env('PAGINATE', 100));
        return $this->successResponder($data);
    }
}
