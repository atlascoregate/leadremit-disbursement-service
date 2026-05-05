<?php

namespace App\Services\PayoutService;

use App\Enum\Channel;
use App\Enum\LogType;
use App\Models\ApiLog;
use App\Models\Charge;
use App\Models\SettlementRef;
use App\Services\AccountingService;
use GuzzleHttp\Client;
use App\Models\Transaction;
use App\Enum\TransactionStatus;
use App\Exceptions\ApiException;
use App\Jobs\WalletJob;
use App\Models\User;
use App\Enum\PaymentType;
use App\Enum\Status;
use App\Enum\TransactionTypes;
use App\Mail\SarepayDisbursementReceipt;
use App\Trait\PlatformChargeTrait;
use App\Trait\ProcessorChargeTrait;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

trait PayoutTrait
{
    use PlatformChargeTrait, ProcessorChargeTrait;

    public function constant($key)
    {
        $data = [
            'base_url' => env('PAYOUT_BASE_URL'),
            'api_key' => env('PAYOUT_API_KEY'),
            'api_secret' => env('PAYOUT_SECRET_KEY'),
            'merchant_name' => env('PAYOUT_MERCHANT_NAME'),
            'merchant_code' => env('PAYOUT_MERCHANT_CODE'),
        ];

        $result  =  $data[$key];
        if (!$result) throw new ApiException('Error getting [' . $key . '] from env');
        return $result;
    }


    public function apiGet($endpoint, $payload = null)
    {

        $client = new Client();
        $request = $client->get(
            $endpoint,
            [
                'json' => $payload,
                'headers' => $this->headers(),
                'exceptions' => false,
                'http_errors' => false
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, null);
        return (json_decode($response));
    }

    public function apiPost($endpoint, $payload)
    {
        $client = new Client();

        $request = $client->post(
            $endpoint,
            [
                'json' => $payload,
                'headers' => $this->headers(),
                'exceptions' => false,
                'http_errors' => false
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, $payload);
        return (json_decode($response));
    }

    protected function headers()
    {
        return [
            'ClientKey' => base64_encode($this->constant('api_key') . ';' . $this->constant('api_secret')),
            'Content-Type' => 'application/json'
        ];
    }
    protected function log($endpoint, $response, $reference = null, $request = null)
    {
        $log_data = [
            'reference' => $reference,
            'endpoint' => $endpoint,
            'request' => json_encode($request),
            'response' => json_encode($response)
        ];
        ApiLog::logApiCall($log_data);
    }

    public function isSuccessfull($response)
    {
        return isset($response->status) && in_array(strtolower($response->status), [strtolower(TransactionStatus::SUCCESS), strtolower(TransactionStatus::COMPLETED)]);
    }


    public function isFailed($response)
    {
        return isset($response->status) && !in_array(strtolower($response->status), [strtolower(TransactionStatus::SUCCESS), strtolower(TransactionStatus::COMPLETED)]);
    }

    public function isFailedHook($response)
    {
        return isset($response->data) &&  isset($response->data->success) && $response->data->success == TransactionStatus::FAILED;
    }

    public function checkResponse($response)
    {
        if (!$this->isSuccessfull($response)) throw new ApiException($response->message ?? json_encode($response), 400);
        return false;
    }



    public function checkTransaction($reference)
    {
        $tnx = Transaction::where('provider_reference', $reference)->first();
        return $tnx;
    }



    public function transferDTO($recipient, $data, $user, $reference)
    {
        if($data['narration'] != null){
            $narration = $data['narration'] . " with reference no : " . $reference;
        }else{
            $narration = 'Payment with reference no : ' . $reference;
        }
        $payload = [

            "reference" => $reference,
            "narration" => $narration,
            "amount" => $data['amount'],
            "bankCode" =>  $data['bank_code'],
            "accountNumber" => $recipient->account_number,
            "merchantName" => $this->constant('merchant_name'),
            "merchantCode" =>  $this->constant('merchant_code'),
            "customerName" => $data["customer_name"]
        ];
        return $payload;
    }

    public function payout($transaction, $data, $user, $reference)
    {
        $recipient = (new PayoutAccount($data))->lookup();
        if (!$recipient)  return  $this->invalidRecipientHandler($transaction);

        $payload = $this->transferDTO($recipient, $data, $user,  $reference);
        $endpoint =  $this->constant('base_url') . '/transfers/process';
        $response = $this->apiPost($endpoint, $payload);


        if (isset($response->status) && ($response->status == 'Pending' || $response->status == 'pending')) {
            $transaction->status = TransactionStatus::PENDING;
            $transaction->meta = json_encode($response);
            $transaction->save();
        } else if ($this->isFailed($response)) {
            $transaction = $this->updateTransaction($transaction, $response, TransactionStatus::FAILED, $recipient);
            //reverse transaction if failed
            $this->reverseDebit($transaction, $user);
        } else if ($this->isSuccessfull($response)) {
            //complete debit leg
            $this->completeDebit($transaction, $user);

            $transaction = $this->updateTransaction($transaction, $response, TransactionStatus::SUCCESSFUL, $recipient);

        } else {
            $transaction = $this->updateRecipient($transaction, $recipient);
        }

        $this->notifyMerchant($transaction);

        return $transaction;
    }

    public function getUpdateTransaction($transaction, $user)
    {
        $endpoint =  $this->constant('base_url') . '/transfers/requery/processor/force';
        $response = $this->apiPost($endpoint, ["reference" => $transaction->reference]);

        if ($this->isFailedData($response) && $transaction->status == TransactionStatus::SUCCESSFUL) {
            AccountingService::reverseSuccessful($transaction, $user);
            $transaction = $this->updateTransactionRequery($transaction, $response, TransactionStatus::FAILED);
        } else if ($this->isSuccessfullData($response) && $transaction->status == TransactionStatus::FAILED) {
            AccountingService::reverseFailed($transaction, $user);
            $transaction = $this->updateTransactionRequery($transaction, $response);
        }

        return $transaction;
    }

    public function isSuccessfullData($response)
    {
        return isset($response->data) && in_array(strtolower($response->data->transaction_status), [strtolower(TransactionStatus::SUCCESS), strtolower(TransactionStatus::COMPLETED)]);
    }


    public function isFailedData($response)
    {
        return isset($response->data) && !in_array(strtolower($response->data->transaction_status), [strtolower(TransactionStatus::SUCCESS), strtolower(TransactionStatus::COMPLETED)]);
    }


    public function updateTransactionRequery($transaction, $response = null, $status = TransactionStatus::SUCCESSFUL, $recipient = null)
    {
        $transaction->status = $status;
        $transaction->provider_status = isset($response->data) ? $response->data->transaction_status : 0;
        $transaction->save();
        return $transaction;
    }


    public function logTransaction($user, $reference, $charge, $data, $recipient = null, $parent_transaction = null)
    {
        $txn_data = [
            'reference' => $reference,
            'user_id' => $user->id,
            'amount' => $data['amount'],
            'net_amount' => $data['amount'] + $charge,
            'charge' => $charge,
            'status' => TransactionStatus::PENDING,
            'recipient_name' => (!empty($data['recipient_name'])) ? $data['recipient_name'] : $recipient?->name,
            'recipient_bank_code' => $data['bank_code'],
            'recipient_account_number' => $data['account_number'],
            'recipient_bank_name' => $data['recipient_bank_name'] ?? null,
            'narration' => $data['narration'] ?? null,
            'customer_reference' => $data['customer_reference'] ?? null,
            'enable_webhook' => $user->enable_webhook,
            'chanel' => $data['channel'],
            'revenue' => $data['revenue'] ?? null,
            'channel_charge' => $data['channel_charge'] ?? null,
            'platform_charge_id' => $data['platform_charge_id'] ?? null,
            'processor_charge_id' => $data['processor_charge_id'] ?? null,
            'parent_transaction_id' => $parent_transaction ? $parent_transaction->id : null,
            'customer_name' => $data['customer_name'] ?? null
        ];
        return Transaction::logTransaction($txn_data);
    }

    public function updateTransaction($transaction, $response = null, $status = TransactionStatus::SUCCESSFUL, $recipient = null)
    {
        $transaction->status = $status;
        $transaction->provider_status = isset($response->data) ? $response->data->status : 0;
        $transaction->provider_reference = isset($response->data) ? $response->data->internalReference : 0;
        $transaction->account_reference = isset($response->data) ? $response->data->channel : 0;
        $transaction->session_id = isset($response->data) ? $response->data->processorReference : null;
        $transaction->save();

        $this->updateSettlementRef($transaction);
        return $transaction;
    }

    /**
     * @param $transaction
     * @return void
     */
    public function updateSettlementRef($transaction): void
    {
        $settlementRef = SettlementRef::where("reference", $transaction->reference)->where("status", Status::PENDING)->first();
        if ($settlementRef) {
            $settlementRef->status = $transaction->status;
            $settlementRef->save();
        }
    }


    public function updateRecipient($transaction, $recipient)
    {
        $transactionRecipient = json_decode($transaction->recipient);
        $transactionRecipient->recipient_name = $recipient->account_name;
        $transaction->recipient = json_encode($transactionRecipient);
        $transaction->save();
        return $transaction;
    }

    public function updateTransactionStatus($transaction, $response, $status = TransactionStatus::SUCCESSFUL)
    {
        $transaction->status = $status;
        $transaction->provider_status = isset($response->message) ? $response->message : null;
        $transaction->provider_reference = isset($response->data) ? $response->data->reference : null;
        $transaction->session_id = isset($response->data) ? $response->data->traceId : null;
        $transaction->save();
        return $transaction;
    }


    /**
     * reverse transaction
     */
    public function reverseDebit(Transaction $transaction, User $user): void
    {
        WalletJob::dispatch($transaction, $user, LogType::REVERSE_DEBIT)->onConnection('disbursement')->onQueue('disbursement');;
    }

    /**
     * @param Transaction $transaction
     * @param User $user
     * @return void
     */
    public function completeDebit(Transaction $transaction, User $user): void
    {
        WalletJob::dispatch($transaction, $user, LogType::DISBURSEMENT_DEBIT)->onConnection('disbursement')->onQueue('disbursement');;
    }


    public function invalidRecipientHandler($transaction)
    {
        $user = User::find($transaction->user_id);
        $transaction->status = TransactionStatus::FAILED;
        $transaction->narration = 'Account Not Found';
        $transaction->save();
        $this->reverseDebit($transaction, $user);
        throw new ApiException($transaction->narration);
        return $transaction;
    }


    private function handleNoAvailableProcessorResponse()
    {
        throw new Exception('No available processor found for the provided bank code.');
    }

    private function mapToSupportedProcessor(string $processor): bool|string
    {
        try {
            $result = match ($processor) {
                "Gtbank"     => Status::GTB,
                "Vfd"     => Status::VFD,
                "Wema"     => Status::WEMA,
                "Nibss"     => Status::NIBSS,
                "Access" => Status::ACCESS,
                "Globus" => Status::GLOBUS,
                default => $this->handleNoAvailableProcessorResponse(),
            };
            return $result;
        } catch (Exception $e) {
            return 'Exception: ' . $e->getMessage();
        }
    }


    /**
     * Get Active Provider
     */

    protected function getActiveProvider($amount, $bankCode)
    {
        $payload = [
            'amount' => $amount,
            'bankCode' => $bankCode
        ];
        $endpoint =  $this->constant('base_url') . '/transfers/channel';
        $response = $this->apiPost($endpoint, $payload);

        if ($this->isFailed($response)) return $this->handleNoAvailableProcessorResponse();

        return $this->mapToSupportedProcessor($response->data->channel);
    }

    /**
     * Get Charge based on active processor
     */
    public function getCharge($user, $amount, $bankCode)
    {
        $activeProvider = $this->getActiveProvider($amount, $bankCode);
        Log::info("" . $activeProvider . " is the active provider for this transaction");
        //get cost settings
        $platformCharge = $this->getPlatformCost(
            $user,
            TransactionTypes::DISBURSEMENT,
            $amount,
            PaymentType::TRANSFER,
            $activeProvider
        );

        Log::info("Platform charge for this transaction is " . ($platformCharge ? $platformCharge->charge : '0'));


        $processorCharge = $this->getProcessorCost(
            TransactionTypes::DISBURSEMENT,
            PaymentType::TRANSFER,
            $amount,
            $activeProvider
        );

        Log::info("Processor charge for this transaction is " . ($processorCharge ? $processorCharge->charge : '0'));


        if (!$platformCharge) return false;

        if (!$processorCharge) return false;

        $actualProcessorCharge = $this->getActualProcessorDeductible($processorCharge, $amount);
        $actualPlatformCharge = $this->getActualPlatformDeductible($platformCharge, $amount);
        $charges = [
            'charge' => $actualPlatformCharge,
            'revenue' => $actualPlatformCharge - $actualProcessorCharge,
            'channel_charge' => $actualProcessorCharge,
            'platform_charge_id' => $platformCharge->id,
            'processor_charge_id' => $processorCharge->id,
            'channel' => $activeProvider,
        ];
        return $charges;
    }

    /**
     *  Reverse successful(on sarepay) transaction that was failed on processor end
     */
    public function reverseSuccessful(Transaction $transaction, User $user): void
    {
        WalletJob::dispatch($transaction, $user, LogType::REVERSE_SUCCESSFUL)->onConnection('disbursement')->onQueue('disbursement');;
    }

    /**
     * Reverse failed(on sarepay) transaction that was successful on processor end
     * @param Transaction $transaction
     * @param User $user
     * @return void
     */
    public function reverseFailed(Transaction $transaction, User $user): void
    {
        WalletJob::dispatch($transaction, $user, LogType::REVERSE_FAILED)->onConnection('disbursement')->onQueue('disbursement');;
    }

    protected function notifyMerchant(Transaction $transaction)
    {
        $users = User::where('parent_id', $transaction->user->id)
            ->where('status', true)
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
