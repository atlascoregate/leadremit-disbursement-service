<?php

namespace App\Http\Controllers\Api;

use Exception;
use Carbon\Carbon;
use App\Enum\Status;
use App\Models\User;
use App\Enum\BalanceTypes;
use App\Enum\LogType;
use App\Utilities\Helpers;
use App\Models\Transaction;
use Illuminate\Http\Request;
use App\Enum\TransactionType;
use App\Enum\TransactionTypes;
use App\Enum\TransactionStatus;
use App\Services\SwitchService;
use Illuminate\Http\JsonResponse;
use App\Models\ExtraConfiguration;
use App\Services\AuditCheckService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Services\PayoutService\PayoutTrait;
use App\Services\PayoutService\PayoutAccount;
use App\Http\Requests\Api\Transfer\DisbursmentRequest;
use App\Http\Requests\Api\RequeryDisbursementServiceRequest;
use App\Http\Requests\Api\Disbursement\ForceProcessorRequeryRequest;
use App\Jobs\DisbursementJob;
use App\Jobs\WalletJob;
use App\Models\DisbursementLimit;
use App\Services\MifosService;
use App\Services\SigmaService;

class DisbursementController extends Controller
{
    use PayoutTrait;


    public function __construct()
    {
        $this->middleware('transactions.delay:1,1')->only('disburseQueue');
    }

    /**
     * @param $reference
     * @return JsonResponse
     */
    public function requery($reference): JsonResponse
    {
        $user = $this->getUser();
        $transaction = Transaction::where(function ($query) use ($user, $reference) {
            $query->where('user_id', $user->id)
                  ->where('reference', $reference)
                  ->orWhere('customer_reference', $reference);
        })->first();

        if (!$transaction) return $this->errorResponder(['status' => TransactionStatus::FAILED, 'message' => 'Transaction not found'], 404, 'Transaction not found');

        $transaction = $transaction->cleanResponse();
        return $this->successResponder($transaction);
    }


    /**
     * Queue Disbursement
     */
    public function disburseQueue(DisbursmentRequest $request): JsonResponse
    {
        Log::info("Received disbursement request: " . json_encode($request->all()));
        $data = $request->all();
        $data['bank_code'] = ($data['bank_code'] === '000013') ? '058' : $data['bank_code'];
        $user = $this->getUser();
        $reference = Helpers::tnxReference();

        $postNoDebitCheck = $this->postNoDebitCheck($user->id);

        if($postNoDebitCheck) return $this->errorResponder(null, 400, 'PND - Unable to complete payout');

        $transactionLimitCheck = $this->dailyTransactionLimitCheck($user->id, $data['amount']);

        if($transactionLimitCheck) return $this->errorResponder(null, 400, 'DTL - Unable to complete payout. Daily Transaction Limit Exceeded');

        $charge = $this->getCharge($user, $data['amount'], $data['bank_code']);

        // if ($charge['channel'] == 'NIBSS' || $charge['channel'] == 'Nibss') return $this->errorResponder(null, 400, 'SNA - Service unavailable at this time. Please try again later');

        if($charge === false) return $this->errorResponder(null, 400, 'CH001 - Unable to complete payout');

        // This is necessary to determine which wallet balance to check
        $parent_transaction = null;
        if ($request->parent_transaction && $request->parent_transaction_type) {
            $parent_transaction = $this->buildParentTransaction($request->parent_transaction, $request->parent_transaction_type);
        }

        if ($parent_transaction) {
            $wallet = $user->checkAccount($data['amount'] + $charge['charge'], BalanceTypes::LOCKED_BALANCE);
        } else {
            $wallet = $user->checkAccount($data['amount'] + $charge['charge']);
        }

        if (!$wallet) return $this->errorResponder(null, 403, 'Insufficient funds to complete payout');

        //Initial check to determine of transaction will trigger a negative available balance
        $walletDebitNegativeCheck = AuditCheckService::walletDebitNegativeCheck($data['amount'] + $charge['charge'], $user, $parent_transaction);
        if($walletDebitNegativeCheck) return $this->errorResponder(null, 403, 'Unable to proceed with transaction.');

        $data['revenue'] = $charge['revenue'];
        $data['channel_charge'] = $charge['channel_charge'];
        $data['platform_charge_id'] = $charge['platform_charge_id'];
        $data['processor_charge_id'] = $charge['processor_charge_id'];
        $data['channel'] = $charge['channel'];


        // Hold on Mifos
        if (App::environment(['local', 'staging'])) {

            $this->holdAmountOnMifos($user->id, $request->parent_transaction, $data['amount']);
        }

        Log::info("Queuing disbursement for user: {$user->id}");

        $transaction =  SwitchService::queueDisbursement($user, $data, $reference, $charge['charge'], $parent_transaction);

        $response = $transaction->cleanResponse();
        return $this->successResponder($response);
    }


    private function holdAmountOnMifos($userId, $transactionId, $amount)
    {
        try {

            $user = User::whereId($userId)->first();

            if ($user->mifos_id) {

                $payload = [
                    "external_id" => $user->mifos_id,
                    "amount"      => $amount,
                    "reason"      => "Temporal amount hold"
                ];

                $mifosService = new MifosService();

                $response = $mifosService->hold($payload);

                $mifosTransactionId = $response['data']['transaction_id'] ?? null;

                if ($mifosTransactionId) {

                    $transaction = Transaction::find($transactionId);
                    $transaction->mifos_transaction_id = $mifosTransactionId;
                    $transaction->save();
                }
            }
        } catch (\Throwable $th) {
            report($th);
        }
    }

    /**
     * @param RequeryDisbursementServiceRequest $request
     * @return JsonResponse
     */
    public function requeryDisbursementService(RequeryDisbursementServiceRequest $request): JsonResponse
    {
        $transactions = Transaction::where("transaction_type", TransactionTypes::DISBURSEMENT)
                                    ->where("payment_type", TransactionTypes::TRANSFER)
                                    ->whereDate("created_at", $request->date)
                                    ->where("channel", $request->channel)
                                    ->where("status", Status::PENDING)
                                    ->take(100)
                                    ->get();

        $count = 0;
        foreach ($transactions as $transaction) {
            if(!$this->isInFinalState($transaction)){
                SwitchService::requery($transaction);
                $count++;
            }
        }

        return $this->successResponder(["message" => "{$count} transactions requeries"]);
    }

    /**
     * @param string $id
     * @param string $type
     * @return null
     */
    private function buildParentTransaction(string $id, string $type)
    {
        $parent_transaction = null;
        switch ($type) {
            case TransactionTypes::VIRTUAL_ACCOUNT :
                $parent_transaction = Transaction::where("id", $id)
                    ->where("transaction_type", TransactionTypes::COLLECTION)
                    ->where("payment_type", TransactionTypes::VIRTUAL_ACCOUNT)
                    ->where("status", Status::FAILED)
                    ->where("refunded", false)
                    ->where("schedule_for_refund", true)
                    ->first();
                break;
            default :
                break;
        }
        return $parent_transaction;
    }

    /**
     * @param $transaction
     * @return bool
     */
    private function isInFinalState($transaction): bool
    {
        return in_array($transaction->status, [TransactionStatus::FAILED, TransactionStatus::SUCCESSFUL]);
    }

    public function getTransactionCharge($user, $amount, $bankCode) {
        $user = User::find($user);
        $charges = $this->getCharge($user, $amount, $bankCode);
        $limit = $this->dailyTransactionLimitCheck($user->id, $amount);
        return $this->successResponder(["charges" => $charges, "limit" => $limit]);
    }

    public function getChannelBalances()
    {
        $balances = (new PayoutAccount())->getChannelBalances();
        return $this->successResponder($balances);
    }

    /**
     * @param ForceProcessorRequeryRequest $request
     * @return JsonResponse
     */
    public function forceProcessorRequery(ForceProcessorRequeryRequest $request): JsonResponse
    {
        try {
            $dateFromThirtyMinutesBack = Carbon::now()->subMinutes(30);
            $transaction = Transaction::where("reference", $request->reference)
                            ->where("created_at", "<", $dateFromThirtyMinutesBack)
                            ->first();
            $transaction = $this->getUpdateTransaction($transaction, $transaction->user);

            return $this->successResponder($transaction);
        } catch (Exception $exception) {
            Log::error($exception->getMessage());
            return $this->errorResponder([], 500, 'Unable to force processor requery for provided reference');
        }
    }

    /**
     * @param int $userid
     * @return bool
     */
    private function postNoDebitCheck(int $userid)
    {
        $pndRecord = ExtraConfiguration::where([
            "user_id"=>$userid,
            "key"=>Status::POST_NO_DEBIT,
            "status" => Status::ACTIVE
        ])->first();
        if(!$pndRecord)
        {
            return false;
        }
        return true;
    }

    /**
     * @param int $userid
     * @return bool
     */
    private function dailyTransactionLimitCheck(int $userid, $amount)
    {
        // Fetch the user's daily limit configuration
        $dailyLimit = ExtraConfiguration::where([
            "user_id"=>$userid,
            "key"=>Status::DAILY_PAYOUT_LIMIT,
            "status" => Status::ACTIVE
        ])->first();

        // Return false if no daily limit configuration exists
        if (!$dailyLimit || !is_numeric($dailyLimit->value)) {

            $user = User::find($userid);
            // Fetch the default daily limit configuration
            $dailyLimit = DisbursementLimit::where([
                "type" => $user->getKyc($userid)->kyc_method,
            ])->first();
        }

        $totalSuccessfulTransactionAmount = Transaction::where([
            "user_id" => $userid,
            "status" => Status::SUCCESSFUL,
            "transaction_type" => TransactionTypes::DISBURSEMENT
        ])->whereBetween("created_at", [
            Carbon::today()->startOfDay(),
            Carbon::today()->endOfDay()
        ])
        ->sum("amount");

        return $totalSuccessfulTransactionAmount + $amount > (float) $dailyLimit->value;

    }

    public function checkLimit($user_id, $amount)
    {
        $limit = $this->dailyTransactionLimitCheck($user_id, $amount);
        return $this->successResponder(["limit" => $limit]);
    }

    public function handleFlagged(Request $request)
    {
        $transaction = Transaction::where('reference', $request->reference)->where('is_flagged', 1)->first();
        if ($transaction == null) return response()->json(["status" => false, "error" => "Invalid operation"], 400);

        if ($request->action === "approve") {
            return $this->handleApproved($transaction);
        }else{
            return $this->handleRejected($transaction);
        }

    }

    private function handleApproved($transaction) {
        DisbursementJob::dispatch($transaction)->onConnection('disbursement')->onQueue('disbursement');
        if ($transaction->status == Status::SUCCESSFUL){
            $transaction->is_flagged = false;
            $transaction->save();
            $this->notifyMerchant($transaction);
        }
        return response()->json(["status" => true, "message" => "Transaction approved successfully"], 200);
    }

    private function handleRejected($transaction) {
        $transaction->status = TransactionStatus::FAILED;
        $transaction->reason = "Transaction flagged";
        $transaction->provider_status = "Transaction flagged";
        $transaction->save();

        $user = User::find($transaction->user_id);

        WalletJob::dispatch($transaction, $user, LogType::REVERSE_DEBIT)->onConnection('disbursement')->onQueue('disbursement');;

        return response()->json(["status" => true, "message" => "Transaction rejected successfully"], 200);
    }
}
