<?php

namespace App\Http\Requests\Api;

use App\Enum\Channel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RequeryDisbursementServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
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
            "channel" => [
                "required",
                Rule::in(Channel::$disbursementServiceChannels)
            ],
            "date" => [
                "required",
                "date"
            ]
        ];
    }
}
