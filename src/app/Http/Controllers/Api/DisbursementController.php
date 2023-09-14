<?php

namespace App\Http\Controllers\Api;

use App\Utilities\Helpers;
use App\Models\Transaction;
use Illuminate\Http\Request;
use App\Enum\TransactionStatus;
use App\Enum\TransactionTypes;
use App\Services\SwitchService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Transfer\DisbursmentRequest;
use App\Http\Requests\Api\Transfer\BulkDisbursmentRequest;
use Illuminate\Support\Facades\Log;
use App\Services\PayoutService\PayoutTrait;

class DisbursementController extends Controller
{
    use PayoutTrait;

    public function requery($reference)
    {
        $user = $this->getUser();
        $transaction = Transaction::where(function ($query) use ($user, $reference) {
            $query->where('user_id', $user->id)
                  ->where('reference', $reference)
                  ->orWhere('customer_reference', $reference);
        })->first();

        if (!$transaction) return $this->errorResponder(['status' => TransactionStatus::FAILED, 'message' => 'Transaction not found'], 404, 'Transaction not found');

        if(!$this->isInFinalState($transaction)){
            $transaction = SwitchService::requery($transaction);
        }

        $transaction = $transaction->cleanResponse();
        return $this->successResponder($transaction);
    }

    private function isInFinalState($transaction){
        return in_array($transaction->status, [TransactionStatus::FAILED, TransactionStatus::SUCCESSFUL]);
    }


    public function disbursePush(Request $request)
    {
        $response = [];
        $transactions = Transaction::where(['status'=> TransactionStatus::PENDING, 'transaction_type' => TransactionTypes::TRANSFER])
            ->get();
        foreach ($transactions as $transaction) {
            $transaction = SwitchService::processQueueDisbursement($transaction);
            $unit_response = $transaction->cleanResponse();
            array_push($response, $unit_response);
        }
        return $this->successResponder($response);
    }


    /**
     * Queue Disbursement
     */
    public function disburseQueue(DisbursmentRequest $request)
    {
        $data = $request->all();
        $user = $this->getUser();
        $reference = Helpers::tnxReference();
        $trx = $data['customer_reference'] ?? $reference; // to cater for existing transaction
        
        $referenceCheck = Transaction::where(['user_id'=> $user->id, 'customer_reference' => $trx, 'transaction_type' => TransactionTypes::TRANSFER])->first();

        if(!empty($referenceCheck)) return $this->errorResponder(null, 400, 'Transaction validation error / Duplicate Reference');

        $charge = $this->getCharge($user, $data['amount'], $data['bank_code']);

        if($charge === false) return $this->errorResponder(null, 400, 'CH001 - Unable to complete payout');

        $wallet = $user->checkAccount($data['amount'] + $charge['charge']);


        if (!$wallet) return $this->errorResponder(null, 403, 'Insufficient funds to complete payout');

        $data['revenue'] = $charge['revenue'];
        $data['channel_charge'] = $charge['channel_charge'];
        $data['platform_charge_id'] = $charge['platform_charge_id'];
        $data['processor_charge_id'] = $charge['processor_charge_id'];
        $data['channel'] = $charge['channel'];

        $transaction =  SwitchService::queueDisbursement($user, $data, $reference, $charge['charge']);
        $response = $transaction->cleanResponse();
        return $this->successResponder($response);
    }

    public function disburse(DisbursmentRequest $request)
    {
        $data = $request->all();
        $user = $this->getUser();
        $reference = Helpers::tnxReference();
        $charge = $this->getCharge($user, $data['amount'], $data['bank_code']);

        if($charge === false) return $this->errorResponder(null, 400, 'CH001 - Unable to complete payout');

        $wallet = $user->checkAccount($data['amount'] + $charge['charge']);

        if (!$wallet) return $this->errorResponder(null, 403, 'Insufficient funds to complete payout');

        $data['revenue'] = $charge['revenue'];
        $data['channel_charge'] = $charge['channel_charge'];
        $data['platform_charge_id'] = $charge['platform_charge_id'];
        $data['processor_charge_id'] = $charge['processor_charge_id'];
        $data['channel'] = $charge['channel'];

        $transaction = SwitchService::disburse($user, $data, $reference, $charge['charge']);
        $response = $transaction->cleanResponse();
        return $this->successResponder($response);
    }

    public function disburseBulk(BulkDisbursmentRequest $request)
    {
        $disbursments = $request->data;
        $user = $this->getUser();
        $response = [];

        foreach ($disbursments as $data) {
            $reference = Helpers::tnxReference();
            $charge =$this->getCharge($user, $data['amount'], $data['bank_code']);

            if($charge === false) return $this->errorResponder(null, 400, 'CH001 - Unable to complete payout');

            $wallet = $user->checkAccount($data['amount'] + $charge['charge']);

            if (!$wallet) return $this->errorResponder(null, 403, 'Insufficient funds to complete bulk payout');

            $data['revenue'] = $charge['revenue'];
            $data['channel_charge'] = $charge['channel_charge'];
            $data['platform_charge_id'] = $charge['platform_charge_id'];
            $data['processor_charge_id'] = $charge['processor_charge_id'];
            $data['channel'] = $charge['channel'];

            $transaction = SwitchService::queueDisbursement($user, $data, $reference, $charge['charge']);
            $unit_response = $transaction->cleanResponse();
            array_push($response, $unit_response);
        }

        return $this->successResponder($response);
    }
}
