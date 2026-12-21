<?php

namespace App\Models;

use App\Enums\VpnFulfillmentType;
use App\Enums\VpnStockStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string $brand
 * @property string $duration_label
 * @property int|null $duration_months
 * @property VpnFulfillmentType $fulfillment_type
 * @property string|null $provider_plan_code
 * @property int $price_kobo
 * @property int|null $cost_kobo
 * @property string|null $description
 * @property array<int, string>|null $features
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class VpnPlan extends Model
{
    use HasFactory;
    use HasPublicUlid;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'ulid',
        'name',
        'slug',
        'brand',
        'duration_label',
        'duration_months',
        'fulfillment_type',
        'provider_plan_code',
        'price_kobo',
        'cost_kobo',
        'description',
        'features',
        'is_active',
        'sort_order',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fulfillment_type' => VpnFulfillmentType::class,
            'duration_months' => 'integer',
            'price_kobo' => 'integer',
            'cost_kobo' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get stock items belonging to this plan.
     */
    public function stockItems(): HasMany
    {
        return $this->hasMany(VpnStockItem::class);
    }

    /**
     * Get available stock items belonging to this plan.
     */
    public function availableStockItems(): HasMany
    {
        return $this->hasMany(VpnStockItem::class)
            ->where('status', VpnStockStatus::AVAILABLE->value);
    }

    /**
     * Get orders for this plan.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(VpnOrder::class);
    }

    /**
     * Check whether the plan is currently in stock (always true for provider plans).
     */
    public function isInStock(): bool
    {
        if ($this->fulfillment_type === VpnFulfillmentType::PROVIDER) {
            return true;
        }

        return $this->availableStockItems()->exists();
    }
}
