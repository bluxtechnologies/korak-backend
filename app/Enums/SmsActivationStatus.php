<?php

namespace App\Enums;

enum SmsActivationStatus: string
{
    case WAITING_SMS = 'waiting_sms';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
    case FAILED = 'failed';

    /**
     * Get the human-readable display label.
     */
    public function label(): string
    {
        return match ($this) {
            self::WAITING_SMS => 'Waiting SMS',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled & Refunded',
            self::EXPIRED => 'Expired',
            self::FAILED => 'Failed',
        };
    }

    /**
     * Get the Bootstrap badge classes for admin UI rendering.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::WAITING_SMS => 'bg-warning-subtle text-warning',
            self::COMPLETED => 'bg-success-subtle text-success',
            self::CANCELLED => 'bg-info-subtle text-info',
            self::EXPIRED => 'bg-secondary-subtle text-secondary',
            self::FAILED => 'bg-danger-subtle text-danger',
        };
    }

    /**
     * Determine whether the activation is still active/open.
     */
    public function isOpen(): bool
    {
        return $this === self::WAITING_SMS;
    }
}
