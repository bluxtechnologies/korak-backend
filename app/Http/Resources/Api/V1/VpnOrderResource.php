<?php

namespace App\Http\Resources\Api\V1;

use App\Models\VpnOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VpnOrder
 */
class VpnOrderResource extends JsonResource
{
    /**
     * Transform the resource into an array (deliverables are masked by default).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'fulfillment_type' => $this->fulfillment_type->value,
            'delivery_email' => $this->delivery_email,
            'amount_kobo' => $this->amount_kobo,
            'amount_ngn' => number_format($this->amount_kobo / 100, 2, '.', ''),
            'refunded_amount_kobo' => $this->refunded_amount_kobo,
            'currency' => $this->currency,
            'has_deliverables' => $this->encrypted_deliverables !== null && $this->encrypted_deliverables !== [],
            'is_revealed' => $this->revealed_at !== null,
            'reveal_count' => $this->reveal_count,
            'revealed_at' => $this->revealed_at?->toIso8601String(),
            'failure_reason' => $this->failure_reason,
            'plan' => $this->whenLoaded('plan', fn (): array => [
                'id' => $this->plan->ulid,
                'name' => $this->plan->name,
                'slug' => $this->plan->slug,
                'brand' => $this->plan->brand,
                'duration_label' => $this->plan->duration_label,
            ]),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
