<?php

namespace App\Http\Controllers\Api;

use App\Enum\Status;
use App\Enum\TransactionStatus;
use App\Enum\TransactionTypes;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Settlement\UpdateApprovalStatusRequest;
use App\Models\Settlement;
use App\Models\SettlementRef;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\PayoutService\PayoutAccount;
use App\Services\PayoutService\PayoutTrait;
use App\Services\SwitchService;
use App\Utilities\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SettlementController extends Controller
{
    use PayoutTrait;

    /**
     * @throws ApiException
     */
    public function approve(UpdateApprovalStatusRequest $request): JsonResponse
    {

        $settlement = Settlement::where("id", $request->settlement_id)->first();
        $settlementRefs = SettlementRef::where("settlement_id", $settlement->id)->get();
        $user = User::where("id", $settlement->user_id)->first();
        foreach ($settlementRefs as $settlementRef) {
            $transaction = Transaction::create(
                [
                    "user_id" => $user->id,
                    "reference" => $settlementRef->reference,
                    "provider_reference" => $settlementRef->reference,
                    "customer_reference" => $settlementRef->reference,
                    "amount" => $settlementRef->amount,
                    "net_amount" => $settlementRef->amount,
                    "charge" => 0,
                    "channel_charge" => 0,
                    "rate" => 0,
                    "transaction_type" => TransactionTypes::SETTLEMENT,
                    "payment_type" => TransactionTypes::SETTLEMENT,
                    "channel" => "Internal",
                    "status" => TransactionStatus::PENDING,
                    "provider_status" => TransactionStatus::PROCESSING,
                    "revenue" => 0,
                    "expected_amount" => $settlementRef->amount,
                ]
            );

            // Call accounting service to credit the available balance
            $credit = AccountingService::completeInitialCredit($transaction, $user);
            if ($credit) {
                // update transaction
                $transaction->status = TransactionStatus::SUCCESSFUL;
                $transaction->provider_status = TransactionStatus::SUCCESSFUL;
                $transaction->save();

                // Initiate a payout
                $this->initiatePayout($transaction, $settlementRef, $user);
            }
        }
        $settlement->approval_status = Status::APPROVED;
        $settlement->save();

        return $this->successResponder([]);
    }


    /**
     * @throws ApiException
     */
    public function retrySettlementDisbursement(SettlementRef $settlementRef): JsonResponse
    {

        $transaction = Transaction::where("provider_refernce", $settlementRef->reference)->orderBy("created_at, desc")->first();
        if($transaction->status !== Status::FAILED) {
            return $this->successResponder([], 400, "The settlement ref is {$transaction->status} you can only retry a failed settlement");
        }

        $user = $settlementRef->user;
        // Call accounting service to credit the available balance
        $credit = AccountingService::completeInitialCredit($transaction, $user);
        if ($credit) {
            // update transaction
            $transaction->status = TransactionStatus::SUCCESSFUL;
            $transaction->provider_status = TransactionStatus::SUCCESSFUL;
            $transaction->save();
            // Initiate a payout
            $this->initiatePayout($transaction, $settlementRef, $user);
        }
        return $this->successResponder([]);
    }

    /**
     * @param UpdateApprovalStatusRequest $request
     * @return JsonResponse
     */
    public function reject(UpdateApprovalStatusRequest $request): JsonResponse
    {
        $settlement = Settlement::where("id", $request->settlement_id)->first();
        $settlement->admin_approval = Status::REJECTED;
        $settlement->settlement_status = Status::FAILED;
        $settlement->save();

        DB::table("settlement_refs")->where("settlement_id", $settlement->id)->update(['status' => Status::FAILED]);

        return $this->successResponder([]);
    }

    /**
     * @throws ApiException
     */
    private function initiatePayout($transaction, $settlementRef, $user): bool|array
    {
        try {
            // handle lookup
            (
            new PayoutAccount(
                [
                    "account_number" => $settlementRef->account_number,
                    "bank_code" => $settlementRef->bank
                ]
            )
            )->lookup();
            // grab the channel
            $charge = $this->getCharge($user, $transaction->net_amount, $settlementRef->bank);

            if($charge === false) {
                Log::info("could not get charge for settlement : {$settlementRef->reference}");
                return false;
            }

            $data = [
                "bank_code" => $settlementRef->bank,
                "amount" => $transaction->net_amount,
                "account_number" => $settlementRef->account_number,
                "narration" => "Disbursement for settlement with ref : {$settlementRef->reference}",
                "customer_reference" => $settlementRef->reference
            ];

            $wallet = $user->checkAccount($data['amount'] + $charge['charge']);


            if (!$wallet) {
                Log::info("count not get wallet for settlement : {$settlementRef->reference}");
                return false;
            }

            $data['revenue'] = $charge['revenue'];
            $data['channel_charge'] = $charge['channel_charge'];
            $data['platform_charge_id'] = $charge['platform_charge_id'];
            $data['processor_charge_id'] = $charge['processor_charge_id'];
            $data['channel'] = $charge['channel'];
            $reference = Helpers::tnxReference();

            $transaction =  SwitchService::queueDisbursement($user, $data, $reference, $charge['charge']);
            return $transaction->cleanResponse();
        } catch (\Exception $exception) {
            Log::info($exception->getMessage());
            return false;
        }
    }
}
