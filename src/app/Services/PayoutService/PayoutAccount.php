<?php

namespace App\Services\PayoutService;

use App\Enum\Channel;
use App\Exceptions\ApiException;
use App\Services\PayoutService\Payout;
use App\Interface\AccountInterface;
use App\Services\BankOperation\StoreAccount;
use Exception;
use Illuminate\Support\Facades\Log;

class PayoutAccount extends Payout implements AccountInterface
{
    public $data;
    public function __construct($data = null)
    {
        $this->data = $data;
    }

    public function getBankList()
    {
        $endpoint = $this->constant('base_url') . '/banks';
        $response = $this->apiGet($endpoint);
        return (isset($response->data)) ? $response->data : null;
    }


    public function lookup()
    {
        $data = $this->data;
        try {
            $bank_data =  (new StoreAccount($data['account_number'], $data['bank_code'], Channel::PAYOUT_SERVICE))->get();
            if (!$bank_data) {
                $endpoint = $this->constant('base_url') . '/transfers/account/lookup';
    
                $payload = [
                    'bankCode' => $data['bank_code'],
                    'accountNumber' => $data['account_number'],
                    'reference' => uniqid()
                ];
    
                $response = $this->apiPost($endpoint, $payload);
                $this->checkResponse($response);
                $bank_data = $response->data ;
                (new StoreAccount($data['account_number'], $data['bank_code'], Channel::PAYOUT_SERVICE, $bank_data))->run();
            }
            $bankDTO = (object) [
                "account_number" => $bank_data->accountNumber,
                "account_name" => $bank_data->accountName,
            ];
            return $bankDTO;
        } catch(Exception $th)
        {
            Log::warning($th);
            return throw new ApiException('Invalid account number provided', 400);
        }
    }

    public function getChannelBalances()
    {
        $endpoint = $this->constant('base_url') . '/channels/balances';
        $response = $this->apiGet($endpoint);
        return (isset($response->data)) ? $response->data : null;
    }
}
