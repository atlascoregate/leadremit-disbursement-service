<?php

namespace App\Services\VFD;

use App\Enum\Channel;
use App\Models\User;
use GuzzleHttp\Client;
use App\Models\Transaction;
use App\Trait\SystemTraits;
use App\Enum\TransactionStatus;
use App\Exceptions\ApiException;

trait VFDTrait
{
    use SystemTraits;

    public function constant($key)
    {
        $data = [
            'base_url' => env('VFD_BASE_URL'),
            'wallet_credential' => env('VFD_WALLET_CREDENTIAL'),
            'token' => env('VFD_TOKEN'),
            'token_url' => env('VFD_TOKEN_URL'),

            'client_id' => env('VFD_CLIENT_ID'),
            'client_bvn' => env('VFD_CLIENT_BVN'),
            'client' => env('VFD_CLIENT'),
            'client_account' => env('VFD_POOL_ACCOUNT'),
            'account_id' => env('VFD_ACCOUNT_ID'),
        ];
        $result  =  $data[$key];
        if (!$result) throw new ApiException('Error getting [' . $key . '] from env');
        return $result;
    }

    public function apiGet($endpoint, $header = [])
    {
        $client = new Client();
        $request = $client->get(
            $endpoint,
            [
                'headers' => $this->setHeaders($header),
                'http_errors' => false,
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, null);
        return (json_decode($response));
    }

    public function apiPost($endpoint, $payload = [], $header = [])
    {
        $client = new Client();
        $request = $client->post(
            $endpoint,
            [
                'json' => $payload,
                'headers' => $this->setHeaders($header),
                'http_errors' => false,
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, $payload);
        return json_decode($response);
    }

    public function apiPut($endpoint, $payload, $header = [])
    {
        $client = new Client();
        $request = $client->put(
            $endpoint,
            [
                'json' => $payload,
                'headers' => $this->setHeaders($header),
                'http_errors' => false,
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, $payload);
        return json_decode($response);
    }

    public function apiPatch($endpoint, $payload, $header = [])
    {
        $client = new Client();
        $request = $client->patch(
            $endpoint,
            [
                'json' => $payload,
                'headers' => $this->setHeaders($header),
                'http_errors' => false,
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response, null, $payload);
        return json_decode($response);
    }


    protected function setHeaders($headers)
    {
        $head = [
            'Authorization' => 'Bearer ' . $this->getToken(),
        ];
        $head = array_merge($head, $headers);
        return $head;
    }

    public function base_url($url)
    {
        return "{$this->constant('base_url')}{$url}?wallet-credentials={$this->constant('wallet_credential')}";
    }

    public function checkResponse($response)
    {
        if (!$this->isSuccessful($response)) throw new ApiException($response->message);
        return true;
    }

    public function isSuccessful($response)
    {
        return isset($response) && ($response->status == VFDEnum::SUCCESSFUL);
    }

    public function isFailed($response)
    {
        return isset($response) && ($response->status == VFDEnum::FAILED);
    }

    public function hasFailed($transaction)
    {
        return $transaction->status == TransactionStatus::FAILED;
    }

    public function transactionType($data)
    {
        return $data['bank_code'] === '999999' ?  'intra' : 'inter';
    }


    public function getToken()
    {
        $key = 'VFD-Token';
        $token = redis()->get($key);
        if ($token) return $token;
        $endpoint = $this->constant('token_url');

        $client = new Client();
        $request = $client->post(
            $endpoint,
            [
                'form_params' => ['grant_type' => 'client_credentials'],
                'headers' => [
                    'Authorization' => 'Basic ' . $this->constant('wallet_credential'),
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'http_errors' => false,
            ]
        );
        $response = $request->getBody()->getContents();
        $this->log($endpoint, $response);
        $response = json_decode($response);

        if ($response && isset($response->access_token)) {
            $token = $response->access_token;
            redis()->put($key, $token, $response->expires_in);
            return $token;
        }
        throw new ApiException('Tokenization Error with message : ' . $response->error_description ?? json_encode($response));
        return $token;
    }


    public function transferDTO($recipient, $data, $user, $reference)
    {
        $payload =  [
            'signature' => hash('sha512', $this->constant('client_account') . $recipient->account->number),

            'fromSavingsId' => $this->constant('account_id'),
            'fromAccount' => $this->constant('client_account'),
            'fromClientId' => $this->constant('client_id'),
            'fromClient' => $this->constant('client'),
            'fromBvn' => $this->constant('client_bvn'),

            'toBank' => $data['bank_code'],
            'toBvn' => $recipient->bvn ?? null,
            'toClientId' => $recipient->clientId,
            'toClient' => $recipient->name,
            'toAccount' => $recipient->account->number,
            'toSavingsId' => $recipient->account->id,
            'toSession' => $recipient->account->id,

            'reference' =>    $reference,
            'remark' => 'Payment ' .    $reference,
            'amount' => $data['amount'],
            'transferType' => $this->transactionType($this->data),
        ];
        return $payload;
    }


    public function payout($transaction, $data, $user, $reference)
    {

        $recipient = (new VFDAccount($data))->details();
        if (!$recipient)  return  $this->invalidRecipientHandler($transaction);
        $payload = $this->transferDTO($recipient, $data, $user,  $reference);
        $endpoint = "{$this->base_url('/wallet2/transfer')}";
        $response = $this->apiPost($endpoint, $payload);

        if ($this->isFailed($response)) {
            $transaction = $this->updateTransaction($transaction, $response, TransactionStatus::FAILED, $recipient);
            $this->user->reverseAccount($transaction);
        } else if ($this->isSuccessful($response)) {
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
            'recipient_name' => $recipient?->name,
            'recipient_bank_code' => $data['bank_code'],
            'recipient_account_number' => $data['account_number'],
            'narration' => $data['narration'] ?? null,
            'customer_reference' => $data['customer_reference'] ?? null,
            'enable_webhook' => $user->enable_webhook,
            'chanel' => Channel::VFD,
        ];
        return Transaction::logTransaction($txn_data);
    }

    public function updateTransaction($transaction, $response = null, $status = TransactionStatus::SUCCESSFUL, $recipient = null)
    {
        $transaction->status = $status;
        $transaction->recipient_name = $recipient?->name;
        $transaction->chanel_comment = isset($response->message) ? $response->message : null;
        $transaction->comment = isset($response->message) ? $response->message : null;
        $transaction->chanel_reference = isset($response->data) ? $response->data->txnId : null;
        $transaction->session_id = isset($response->data) ? $response->data->sessionId : null;
        $transaction->is_processed = true;
        $transaction->save();
        return $transaction;
    }

    public function updateRecipient($transaction, $recipient)
    {
        $transaction->recipient_name = $recipient?->name;
        $transaction->save();
        return $transaction;
    }

    public function updateTransactionStatus($transaction, $response, $status = TransactionStatus::SUCCESSFUL)
    {
        $transaction->status = $status;
        $transaction->chanel_comment = isset($response->message) ? $response->message : null;
        $transaction->chanel_reference = isset($response->data) ? $response->data->TxnId : null;
        $transaction->session_id = isset($response->data) ? $response->data->sessionId : null;
        $transaction->is_processed = true;
        $transaction->save();
        return $transaction;
    }


    public function invalidRecipientData($transaction)
    {
        $user = User::find($transaction->user_id);
        $transaction->status = TransactionStatus::FAILED;
        $transaction->comment = 'Account Not Found';
        $transaction->is_processed = true;
        $transaction->save();
        $user->reverseAccount($transaction);
        return $transaction;
    }
}
