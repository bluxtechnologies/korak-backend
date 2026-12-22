<?php

namespace App\Services\Email;

use App\Contracts\EmailProviderContract;
use App\Services\Email\Drivers\RestEmailActivationDriver;
use InvalidArgumentException;

class EmailProviderManager
{
    /**
     * Create a new EmailProviderManager instance.
     */
    public function __construct(
        protected EmailSettingsService $settings,
    ) {}

    /**
     * Resolve the currently configured email provider driver instance.
     */
    public function driver(?string $name = null): EmailProviderContract
    {
        $driver = $name ?: $this->settings->getDriver();

        return match ($driver) {
            'rest_v1' => app(RestEmailActivationDriver::class),
            default => throw new InvalidArgumentException("Unsupported email provider driver [{$driver}]."),
        };
    }

    /**
     * Return all available driver options for Admin selection.
     *
     * @return array<string, string>
     */
    public function availableDrivers(): array
    {
        return [
            'rest_v1' => 'REST v1 Email Gateway (Shared / Default)',
        ];
    }
}
