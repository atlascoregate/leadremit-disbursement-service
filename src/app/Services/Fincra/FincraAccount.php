<?php

namespace App\Services\Fincra;

use App\Enum\Channel;
use App\Services\Fincra\Fincra;
use App\Interface\AccountInterface;
use App\Services\BankOperation\StoreAccount;

class FincraAccount extends Fincra implements AccountInterface
{
    public $data;
    public function __construct($data)
    {
        $this->data = $data;
    }

    public function lookup()
    {
        $data = $this->data;
        $bank_data =  (new StoreAccount($data['account_number'], $data['bank_code'], Channel::FINCRA))->get();
        if (!$bank_data) {


            $endpoint = $this->constant('base_url') . '/core/accounts/resolve';

            $payload = [
                'bankCode' => $data['bank_code'],
                'accountNumber' => $data['account_number']
            ];

            $response = $this->apiPost($endpoint, $payload);
            $this->checkResponse($response);
            $bank_data = $response->data;
            (new StoreAccount($data['account_number'], $data['bank_code'], Channel::FINCRA, $bank_data))->run();
        }
        $bankDTO = (object) [
            "account_number" => $bank_data->accountNumber,
            "account_name" => $bank_data->accountName,
        ];
        return $bankDTO;
    }
}
