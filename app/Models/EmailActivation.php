<?php

namespace App\Models;

use App\Enums\EmailActivationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $ulid
 * @property int $customer_id
 * @property string $reference
 * @property string|null $batch_reference
 * @property string $provider
 * @property string|null $provider_email_id
 * @property string $site
 * @property string $domain
 * @property string $email_address
 * @property string|null $verification_code
 * @property string|null $email_message
 * @property float $provider_cost_usd
 * @property float $fx_rate
 * @property float $markup_percent
 * @property int $amount_kobo
 * @property string $currency
 * @property EmailActivationStatus $status
 * @property Carbon|null $received_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $refunded_at
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EmailActivation extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'ulid',
        'customer_id',
        'reference',
        'batch_reference',
        'provider',
        'provider_email_id',
        'site',
        'domain',
        'email_address',
        'verification_code',
        'email_message',
        'provider_cost_usd',
        'fx_rate',
        'markup_percent',
        'amount_kobo',
        'currency',
        'status',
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
            'provider_cost_usd' => 'float',
            'fx_rate' => 'float',
            'markup_percent' => 'float',
            'amount_kobo' => 'integer',
            'status' => EmailActivationStatus::class,
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'refunded_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Boot the model and auto-generate ULIDs.
     */
    protected static function booted(): void
    {
        static::creating(function (self $activation): void {
            if (empty($activation->ulid)) {
                $activation->ulid = (string) Str::ulid();
            }
        });
    }

    /**
     * Get the customer that owns this email activation.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the customer-facing NGN amount formatted as a float.
     */
    public function amountNaira(): float
    {
        return round($this->amount_kobo / 100, 2);
    }
}
