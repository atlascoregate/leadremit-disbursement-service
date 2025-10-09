<?php

namespace App\Http\Controllers;

use App\Mail\SarepayDisbursementReceipt;
use Exception;
use App\Models\User;
use App\Models\ApiLog;
use App\Models\Charge;
use App\Models\Transaction;
use App\Utilities\Redis;
use App\Utilities\Helpers;
use App\Services\LogService;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Trait\ProcessorChargeTrait;
use App\Trait\PlatformChargeTrait;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests, ProcessorChargeTrait, PlatformChargeTrait;

    protected function getUser()
    {
        $user = session()->get('current_user');
        return User::find($user->id);
    }



    protected function logActivity($description, $user_id = null, $request = '')
    {
        (new LogService())->log($request, $description, $user_id);
    }

    protected function helper()
    {
        return new Helpers();
    }

    protected function redis()
    {
        return new Redis();
    }

    protected function responder($data, $statusCode = 200, $message = null, $header = [])
    {
        return (new Helpers())->responder($data, $statusCode, $message, $header);
    }

    public function errorResponder($data, $statusCode = 500, $message = 'Action was Unsuccesfull', $header = [])
    {
        return (new Helpers())->errorResponder($data, $statusCode, $message, $header);
    }

    protected function successResponder($data, $statusCode = 200, $message = 'Action was Succesfull', $header = [])
    {
        return (new Helpers())->successResponder($data, $statusCode, $message, $header);
    }


    protected function apiLog($endpoint, $response, $reference = null, $request = null)
    {
        $log_data = [
            'reference' => $reference,
            'endpoint' => $endpoint,
            'request' => json_encode($request),
            'response' => json_encode($response)
        ];
        ApiLog::logApiCall($log_data);
    }

    protected function notifyMerchant(Transaction $transaction)
    {
        $users = User::where('parent_id', $transaction->user->id)
            ->where('status', false)
            ->latest()
            ->pluck('email');

        $users[] = $transaction->user->email;
        try {
            Mail::to($users)->send(new SarepayDisbursementReceipt($transaction));
        } catch (Throwable $th) {
            Log::error("Error sending payment receipt mail for transaction with reference " . $transaction->reference . " with error: " . $th->getMessage());
        }

        return;
    }
}
