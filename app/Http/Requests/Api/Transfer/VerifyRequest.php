<?php

namespace App\Http\Requests\Api\Transfer;

use App\Http\Requests\Api\ApiRequest;


class VerifyRequest extends ApiRequest
{

    public function rules()
    {
        return [
            'bank_code' => 'required|exists:banks,code',
            'account_number' => 'required',
        ];
    }
}
