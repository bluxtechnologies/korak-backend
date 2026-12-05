<?php

namespace App\Enums;

enum AdminRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Support = 'support';

    /**
     * Get the human-readable label for this role.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Support => 'Support',
        };
    }

    /**
     * Get the Bootstrap badge classes for this role.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::SuperAdmin => 'bg-primary-subtle text-primary',
            self::Admin => 'bg-info-subtle text-info',
            self::Support => 'bg-secondary-subtle text-secondary',
        };
    }
}
