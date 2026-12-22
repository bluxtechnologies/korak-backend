<?php

namespace App\Http\Requests\Api\V1\Email;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseEmailBatchRequest extends FormRequest
{
    /**
     * Determine if the customer is authorized to make this request.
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
            'site' => ['required', 'string', 'max:120'],
            'domain' => ['required', 'string', 'max:120'],
            'count' => ['required', 'integer', 'min:1', 'max:10'],
            'max_price_usd' => ['nullable', 'numeric', 'min:0.0001'],
        ];
    }
}
