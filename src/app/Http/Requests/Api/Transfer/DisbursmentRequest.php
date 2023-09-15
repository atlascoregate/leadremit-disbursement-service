<?php

namespace App\Http\Requests\Api\Transfer;

use App\Http\Requests\Api\ApiRequest;
use Illuminate\Validation\Rule;


class DisbursmentRequest extends ApiRequest
{

    public function rules()
    {
        return [
            'bank_code' => 'required',
            'amount' => 'required',
            'account_number' => 'required',
            'narration' => 'sometimes',
            'customer_reference' => [
                'required',
                Rule::unique('transactions', 'customer_reference')
            ],
        ];
    }
}
