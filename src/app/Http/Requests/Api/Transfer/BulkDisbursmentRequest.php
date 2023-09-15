<?php

namespace App\Http\Requests\Api\Transfer;

use App\Http\Requests\Api\ApiRequest;
use Illuminate\Validation\Rule;


class BulkDisbursmentRequest extends ApiRequest
{

    public function rules()
    {
        return [

            "data"    => "required|array|max:50",
            'data.*.bank_code' => 'required',
            'data.*.amount' => 'required',
            'data.*.account_number' => 'required',
            'data.*.narration' => 'sometimes',
            'data.*.customer_reference' => [
                'required',
                Rule::unique('transactions', 'customer_reference')
            ],
        ];
    }
}
