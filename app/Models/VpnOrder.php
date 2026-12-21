<?php

namespace App\Models;

use App\Enums\VpnFulfillmentType;
use App\Enums\VpnOrderStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property string $reference
 * @property int $customer_id
 * @property int $vpn_plan_id
 * @property int|null $vpn_stock_item_id
 * @property VpnFulfillmentType $fulfillment_type
 * @property string|null $provider_driver
 * @property string|null $provider_order_id
 * @property string|null $provider_environment
 * @property string $client_reference
 * @property string|null $delivery_email
 * @property int $amount_kobo
 * @property int $refunded_amount_kobo
 * @property string $currency
 * @property VpnOrderStatus $status
 * @property array<string, mixed>|null $encrypted_deliverables
 * @property array<string, mixed>|null $provider_metadata
 * @property string|null $failure_reason
 * @property Carbon|null $revealed_at
 * @property int $reveal_count
 * @property Carbon|null $completed_at
 * @property Carbon|null $refunded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 * @property-read VpnPlan $plan
 * @property-read VpnStockItem|null $stockItem
 */
class VpnOrder extends Model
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
        'reference',
        'customer_id',
        'vpn_plan_id',
        'vpn_stock_item_id',
        'fulfillment_type',
        'provider_driver',
        'provider_order_id',
        'provider_environment',
        'client_reference',
        'delivery_email',
        'amount_kobo',
        'refunded_amount_kobo',
        'currency',
        'status',
        'encrypted_deliverables',
        'provider_metadata',
        'failure_reason',
        'revealed_at',
        'reveal_count',
        'completed_at',
        'refunded_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'encrypted_deliverables',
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
            'status' => VpnOrderStatus::class,
            'amount_kobo' => 'integer',
            'refunded_amount_kobo' => 'integer',
            'encrypted_deliverables' => 'encrypted:array',
            'provider_metadata' => 'array',
            'revealed_at' => 'datetime',
            'reveal_count' => 'integer',
            'completed_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * Get the customer who placed this order.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the VPN plan for this order.
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(VpnPlan::class, 'vpn_plan_id');
    }

    /**
     * Get the allocated stock item, if fulfilled from inventory.
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(VpnStockItem::class, 'vpn_stock_item_id');
    }
}
