<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\VpnFulfillmentType;
use App\Models\VpnPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VpnPlan
 */
class VpnPlanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availableStock = $this->fulfillment_type === VpnFulfillmentType::STOCK
            ? (int) ($this->available_stock_items_count ?? $this->availableStockItems()->count())
            : null;

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'brand' => $this->brand,
            'duration_label' => $this->duration_label,
            'duration_months' => $this->duration_months,
            'fulfillment_type' => $this->fulfillment_type->value,
            'price_kobo' => $this->price_kobo,
            'price_ngn' => number_format($this->price_kobo / 100, 2, '.', ''),
            'description' => $this->description,
            'features' => $this->features ?? [],
            'in_stock' => $this->fulfillment_type === VpnFulfillmentType::PROVIDER ? true : $availableStock > 0,
            'available_stock' => $availableStock,
            'is_active' => $this->is_active,
        ];
    }
}
