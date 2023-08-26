<?php

namespace App\Services\Fincra;

use App\Enum\Channel;
use App\Enum\LogType;
use App\Models\ApiLog;
use App\Models\Charge;
use GuzzleHttp\Client;
use App\Models\Transaction;
use App\Enum\TransactionStatus;
use App\Exceptions\ApiException;
use App\Jobs\WalletJob;
use App\Models\User;

trait FincraTrait
{

    public function constant($key)
    {
        $data = [
            'base_url' => env('FINCRA_BASE_URL'),
            'api_key' => env('FINCRA_API_KEY'),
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
                'form_params' => $payload,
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
                'form_params' => $payload,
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
            'api-key' => $this->constant('api_key'),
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
        return isset($response->success) && $response->success;
    }


    public function isFailed($response)
    {
        return isset($response->success) && !$response->success;
    }

    public function isFailedHook($response)
    {
        return isset($response->data) &&  isset($response->data->success) && $response->data->success == TransactionStatus::FAILED;
    }

    public function checkResponse($response)
    {
        if (!$this->isSuccessfull($response)) throw new ApiException($response->error ?? json_encode($response));
        return false;
    }

    public function extractBankCode($bankName)
    {
        return '111';
    }

    protected function getCharge($user, $amount)
    {
        $charge = Charge::where('user_id', $user->id)
            ->where('transaction_type', 'PAYOUT')
            ->first();
        return $charge ? $charge->charge : 20;
    }

    public function checkTransaction($reference)
    {
        $tnx = Transaction::where('provider_reference', $reference)->first();
        return $tnx;
    }

    protected function businessId()
    {
        $business = cache()->get('fincra_business_detail');
        if (!$business) {
            $endpoint = $this->constant('base_url') . '/profile/business/me';
            $response = $this->apiGet($endpoint);

            if ($response && $response->success) {
                $business =  cache()->rememberForever('fincra_business_detail', function () use ($response) {
                    return $response->data;
                });
            } else {
                if (!$response) {
                    throw new ApiException('Error getting Business Detail');
                }
            }
        }
        return $business->_id;
    }


    public function transferDTO($recipient, $data, $user, $reference)
    {
        $payload = [
            "business" => $this->businessId(),
            "sourceCurrency" => 'NGN',
            "destinationCurrency" => 'NGN',
            "paymentDestination" => "bank_account",
            "customerReference" => $reference,
            "description" => 'Payment with reference no : ' . $reference,
            "amount" => $data['amount'],
            "beneficiary" => [
                "country" => "ng",
                "type" => "individual",
                "bankCode" =>  $data['bank_code'],
                "firstName" => $user->name,
                "lastName" =>  $user->name,
                "phone" => $user->phone,
                "email" => $user->email,
                "accountHolderName" => $recipient->account_name,
                "accountNumber" => $recipient->account_number,
            ],
        ];
        return $payload;
    }

    public function payout($transaction, $data, $user, $reference)
    {
        $recipient = (new FincraAccount($data))->lookup();
        if (!$recipient)  return  $this->invalidRecipientHandler($transaction);

        $payload = $this->transferDTO($recipient, $data, $user,  $reference);
        $endpoint =  $this->constant('base_url') . '/disbursements/payouts';
        $response = $this->apiPost($endpoint, $payload);


        if ($this->isFailed($response)) {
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
        return $transaction;
    }

    public function logTransaction($user, $reference, $charge, $data, $recipient = null)
    {
        $txn_data = [
            'reference' => $reference,
            'user_id' => $user->id,
            'amount' => $data['amount'],
            'net_amount' => $data['amount'] + $charge,
            'charge' => $charge,
            'status' => TransactionStatus::PENDING,
            'recipient_name' => (!empty($data['recipient_name']))? $data['recipient_name'] : $recipient?->name,
            'recipient_bank_code' => $data['bank_code'],
            'recipient_account_number' => $data['account_number'],
            'narration' => $data['narration'] ?? null,
            'customer_reference' => $data['customer_reference'] ?? null,
            'enable_webhook' => $user->enable_webhook,
            'chanel' => Channel::FINCRA,
        ];
        return Transaction::logTransaction($txn_data);
    }


    public function updateTransaction($transaction, $response = null, $status = TransactionStatus::SUCCESSFUL, $recipient = null)
    {
        $transaction->status = $status;
        $transaction->provider_status = isset($response->error)  ? $response->error : (isset($response->message) ? $response->message : null);
        $transaction->provider_reference = isset($response->data) ? $response->data->reference : null;
        $transaction->save();
        return $transaction;
    }


    public function updateRecipient($transaction, $recipient)
    {
        $transaction->recipient_name = $recipient->account_name;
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
    public function reverseDebit(object $transaction, User $user)
    {
        $transactionData = [
            "amount" => $transaction->net_amount,
            "walletLogData" => [
                "transaction_id" => $transaction->id,
                "description" => "Reversal for - Disbursement with reference no : ". $transaction->reference,
                "chanel" => Channel::FINCRA,
                "transaction_type" => "disbursement"
            ]
        ];
        WalletJob::dispatch($transactionData, $user, LogType::REVERSE_DEBIT)->onConnection('disbursement')->onQueue('disbursement');
    }

    /**
     * Complete debit legs
     */
    public function completeDebit(object $transaction, User $user)
    {
        $transactionData = [
            "amount" => $transaction->net_amount,
            "walletLogData" => [
                "transaction_id" => $transaction->id,
                "description" => "Disbursement for transaction with reference no : ". $transaction->reference,
                "chanel" => Channel::FINCRA,
                "transaction_type" => "disbursement"
            ]
        ];
        WalletJob::dispatch($transactionData, $user, LogType::DISBURSEMENT_DEBIT)->onConnection('disbursement')->onQueue('disbursement');
    }

}
