<?php

namespace App\Models;

use App\Enums\SmsActivationStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $customer_id
 * @property string $reference
 * @property string $provider
 * @property string|null $provider_activation_id
 * @property string $service_code
 * @property string $service_name
 * @property int $country_id
 * @property string $country_name
 * @property string|null $country_phone_code
 * @property string|null $operator
 * @property string $phone_number
 * @property string|null $sms_code
 * @property string|null $sms_text
 * @property string|float $provider_cost_usd
 * @property string|float $fx_rate
 * @property string|float $markup_percent
 * @property int $amount_kobo
 * @property string $currency
 * @property SmsActivationStatus $status
 * @property bool $can_resend_sms
 * @property Carbon|null $expires_at
 * @property Carbon|null $received_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $refunded_at
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 */
class SmsActivation extends Model
{
    use HasFactory;
    use HasPublicUlid;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'sms_activations';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'ulid',
        'customer_id',
        'reference',
        'provider',
        'provider_activation_id',
        'service_code',
        'service_name',
        'country_id',
        'country_name',
        'country_phone_code',
        'operator',
        'phone_number',
        'sms_code',
        'sms_text',
        'provider_cost_usd',
        'fx_rate',
        'markup_percent',
        'amount_kobo',
        'currency',
        'status',
        'can_resend_sms',
        'expires_at',
        'received_at',
        'cancelled_at',
        'completed_at',
        'refunded_at',
        'metadata',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'country_id' => 'integer',
            'provider_cost_usd' => 'decimal:6',
            'fx_rate' => 'decimal:4',
            'markup_percent' => 'decimal:2',
            'amount_kobo' => 'integer',
            'status' => SmsActivationStatus::class,
            'can_resend_sms' => 'boolean',
            'expires_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'refunded_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the customer that owns this SMS activation.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Retrieve the model for a bound value by ULID, reference, or numeric internal ID.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     * @return Model|null
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        return $this->where('ulid', $value)
            ->orWhere('reference', $value)
            ->orWhere(function ($query) use ($value): void {
                if (is_numeric($value)) {
                    $query->where('id', (int) $value);
                }
            })
            ->first();
    }
}
