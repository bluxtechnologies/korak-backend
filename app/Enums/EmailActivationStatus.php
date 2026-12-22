<?php

namespace App\Enums;

enum EmailActivationStatus: string
{
    case WAITING_EMAIL = 'waiting_email';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';

    /**
     * Get the human-readable display label.
     */
    public function label(): string
    {
        return match ($this) {
            self::WAITING_EMAIL => 'Waiting Email',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled & Refunded',
            self::FAILED => 'Failed',
        };
    }

    /**
     * Get the Bootstrap badge classes for admin UI rendering.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::WAITING_EMAIL => 'bg-warning-subtle text-warning',
            self::COMPLETED => 'bg-success-subtle text-success',
            self::CANCELLED => 'bg-info-subtle text-info',
            self::FAILED => 'bg-danger-subtle text-danger',
        };
    }

    /**
     * Determine whether the activation is still open/waiting for an email.
     */
    public function isOpen(): bool
    {
        return $this === self::WAITING_EMAIL;
    }
}
