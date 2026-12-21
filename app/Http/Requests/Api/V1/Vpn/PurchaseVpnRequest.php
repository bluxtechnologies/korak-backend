<?php

namespace App\Http\Requests\Api\V1\Vpn;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseVpnRequest extends FormRequest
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
            'plan_id' => ['required', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ];
    }
}
