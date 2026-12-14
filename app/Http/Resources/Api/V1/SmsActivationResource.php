<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\ApiResource;
use App\Models\SmsActivation;
use Illuminate\Http\Request;

/**
 * @mixin SmsActivation
 */
class SmsActivationResource extends ApiResource
{
    /**
     * Transform the SMS activation into a clean, provider-agnostic API array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'service_code' => $this->service_code,
            'service_name' => $this->service_name,
            'country_id' => $this->country_id,
            'country_name' => $this->country_name,
            'country_phone_code' => $this->country_phone_code,
            'operator' => $this->operator,
            'phone_number' => $this->phone_number,
            'sms_code' => $this->sms_code,
            'sms_text' => $this->sms_text,
            'amount' => $this->amount_kobo,
            'amount_formatted' => '₦'.number_format($this->amount_kobo / 100, 2),
            'currency' => $this->currency,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'can_resend_sms' => (bool) $this->can_resend_sms,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
