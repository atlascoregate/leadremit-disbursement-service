<?php

namespace App\Http\Requests\Api\Settlement;

use App\Enum\Status;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApprovalStatusRequest extends FormRequest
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
            "settlement_id" => [
                "required",
                Rule::exists("settlements", "id")->where("approval_status", Status::PENDING)
            ]
        ];
    }
}
