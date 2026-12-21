<?php

namespace App\Services\Vpn;

use App\Contracts\VpnProviderContract;
use App\Services\Vpn\Drivers\AggregatorV1Driver;
use InvalidArgumentException;

class VpnProviderManager
{
    /**
     * Create a new VPN provider manager instance.
     */
    public function __construct(
        protected VpnSettingsService $settings,
    ) {}

    /**
     * Resolve the currently configured VPN provider driver instance.
     */
    public function driver(?string $name = null): VpnProviderContract
    {
        $driver = $name ?: $this->settings->getDriver();

        return match ($driver) {
            'aggregator_v1' => app(AggregatorV1Driver::class),
            default => throw new InvalidArgumentException("Unsupported VPN provider driver [{$driver}]."),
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
            'aggregator_v1' => 'Aggregator REST v1 (HMAC-Signed JSON Gateway)',
        ];
    }
}
