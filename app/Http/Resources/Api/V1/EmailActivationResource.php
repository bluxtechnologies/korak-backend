<?php

namespace App\Http\Resources\Api\V1;

use App\Models\EmailActivation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmailActivation
 */
class EmailActivationResource extends JsonResource
{
    /**
     * Transform the email activation resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'batch_reference' => $this->batch_reference,
            'site' => $this->site,
            'domain' => $this->domain,
            'email_address' => $this->email_address,
            'verification_code' => $this->verification_code,
            'email_message' => $this->email_message,
            'amount_kobo' => $this->amount_kobo,
            'amount_ngn' => $this->amountNaira(),
            'currency' => $this->currency,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_open' => $this->status->isOpen(),
            'received_at' => $this->received_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
