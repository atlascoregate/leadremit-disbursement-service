<?php

namespace App\Services\VFD;

use App\Enum\Channel;
use App\Interface\AccountInterface;
use App\Services\BankOperation\StoreAccount; 

class VFDAccount extends VFD implements AccountInterface
{
    public $data;
    public function __construct($data)
    {
        $this->data = $data;
    }

    public function details()
    {
        $data = $this->data;
        $bank =  (new StoreAccount($data['account_number'], $data['bank_code'], Channel::VFD))->get();
        if ($bank) return  $bank;
        $endpoint = "{$this->base_url('/wallet2/transfer/recipient')}&transfer_type=inter&bank={$data['bank_code']}&accountNo={$data['account_number']}";
        $response = $this->apiGet($endpoint);
        if (!$this->isSuccessful($response))return false;
        (new StoreAccount($data['account_number'], $data['bank_code'], Channel::VFD, $response->data))->run();
        return $response->data;
    }

    public function lookup()
    {
        $data = $this->data;
        $bank_data =  (new StoreAccount($data['account_number'], $data['bank_code'], Channel::VFD))->get();
        if (!$bank_data) {
            $endpoint = "{$this->base_url('/wallet2/transfer/recipient')}&transfer_type=inter&bank={$data['bank_code']}&accountNo={$data['account_number']}";
            $response = $this->apiGet($endpoint);
            $this->checkResponse($response);
            $bank_data = $response->data;
            (new StoreAccount($data['account_number'], $data['bank_code'], Channel::VFD, $bank_data))->run();
        };
        $bankDTO = (object)  [
            "account_number" =>  $bank_data->account->number,
            "account_name" => $bank_data->name,
        ];
        return $bankDTO;

        return $response->data;
    }
}
