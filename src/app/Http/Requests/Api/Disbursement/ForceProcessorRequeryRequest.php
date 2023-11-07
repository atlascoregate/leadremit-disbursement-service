<?php

namespace App\Http\Requests\Api\Disbursement;

use App\Enum\Status;
use App\Enum\TransactionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ForceProcessorRequeryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            "reference" => [
                "required",
                Rule::exists("transactions", "reference")->whereNot("status", TransactionStatus::PENDING)
            ]
        ];
    }
}
