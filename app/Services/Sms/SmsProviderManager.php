<?php

namespace App\Services\Sms;

use App\Contracts\SmsProviderContract;
use App\Services\Sms\Drivers\RestActivationDriver;
use InvalidArgumentException;

class SmsProviderManager
{
    /**
     * Create a new SMS provider manager instance.
     */
    public function __construct(
        protected SmsSettingsService $settings,
    ) {}

    /**
     * Resolve the currently configured SMS provider driver instance.
     */
    public function driver(?string $name = null): SmsProviderContract
    {
        $driver = $name ?: $this->settings->getDriver();

        return match ($driver) {
            'rest_v1' => app(RestActivationDriver::class),
            default => throw new InvalidArgumentException("Unsupported SMS provider driver [{$driver}]."),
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
            'rest_v1' => 'REST v1 + Compatible Stub Gateway (Default)',
        ];
    }
}
