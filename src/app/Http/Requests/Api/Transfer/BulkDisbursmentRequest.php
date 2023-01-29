<?php

namespace App\Http\Requests\Api\Transfer;

use App\Http\Requests\Api\ApiRequest;


class BulkDisbursmentRequest extends ApiRequest
{

    public function rules()
    {
        return [

            "data"    => "required|array|max:50",
            'data.*.bank_code' => 'required|exists:banks,code',
            'data.*.amount' => 'required',
            'data.*.account_number' => 'required',
            'data.*.narration' => 'sometimes',
            'data.*.customer_reference' => 'sometimes',
        ];
    }
}
