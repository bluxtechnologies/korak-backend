<?php

namespace App\Models;

use App\Enums\VpnStockStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $vpn_plan_id
 * @property VpnStockStatus $status
 * @property array<string, mixed> $encrypted_payload
 * @property string|null $batch_reference
 * @property int|null $vpn_order_id
 * @property int|null $created_by_admin_id
 * @property Carbon|null $sold_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read VpnPlan $plan
 */
class VpnStockItem extends Model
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
        'vpn_plan_id',
        'status',
        'encrypted_payload',
        'batch_reference',
        'vpn_order_id',
        'created_by_admin_id',
        'sold_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'encrypted_payload',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VpnStockStatus::class,
            'encrypted_payload' => 'encrypted:array',
            'sold_at' => 'datetime',
        ];
    }

    /**
     * Get the VPN plan this stock item belongs to.
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(VpnPlan::class, 'vpn_plan_id');
    }

    /**
     * Get the admin who uploaded this stock item.
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }
}
