<?php

namespace App\Http\Requests\Api\Transfer;

use App\Http\Requests\Api\ApiRequest;


class DisbursmentRequest extends ApiRequest
{

    public function rules()
    {
        return [
            'bank_code' => 'required|exists:banks,code',
            'amount' => 'required',
            'account_number' => 'required',

            'narration' => 'sometimes',
            'customer_reference' => 'sometimes',
        ];
    }
}
