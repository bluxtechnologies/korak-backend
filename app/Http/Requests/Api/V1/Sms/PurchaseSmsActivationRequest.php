<?php

namespace App\Http\Requests\Api\V1\Sms;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseSmsActivationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'service_code' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'service_name' => ['nullable', 'string', 'max:120'],
            'country_id' => ['required', 'integer', 'min:0', 'max:9999'],
            'country_name' => ['nullable', 'string', 'max:120'],
            'operator' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9!_,-]+$/'],
        ];
    }
}
