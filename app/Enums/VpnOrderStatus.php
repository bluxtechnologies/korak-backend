<?php

namespace App\Enums;

enum VpnOrderStatus: string
{
    case PENDING = 'pending';
    case ACTIVE = 'active';
    case RENEWED = 'renewed';
    case EXPIRED = 'expired';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';

    /**
     * Determine whether the status represents a failed/cancelled/refunded state.
     */
    public function isRefundableFailure(): bool
    {
        return in_array($this, [self::FAILED, self::CANCELLED, self::REFUNDED], true);
    }

    /**
     * Determine whether the status is terminal.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::EXPIRED, self::FAILED, self::CANCELLED, self::REFUNDED], true);
    }
}
