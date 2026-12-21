<?php

namespace App\Services\Vpn;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class VpnSettingsService
{
    public const KEY_DRIVER = 'vpn_provider_driver';

    public const KEY_ENVIRONMENT = 'vpn_provider_environment';

    public const KEY_BASE_URL = 'vpn_provider_base_url';

    public const KEY_API_KEY = 'vpn_provider_api_key';

    public const KEY_SIGNING_SECRET = 'vpn_provider_signing_secret';

    public const KEY_WEBHOOK_SECRET = 'vpn_provider_webhook_secret';

    public const KEY_TIMEOUT = 'vpn_provider_timeout';

    /**
     * Get the active VPN provider driver identifier.
     */
    public function getDriver(): string
    {
        $val = Setting::getValue(self::KEY_DRIVER);

        return is_string($val) && trim($val) !== ''
            ? trim($val)
            : (string) config('services.vpn.driver', 'aggregator_v1');
    }

    /**
     * Get the active provider environment ('sandbox' or 'live').
     */
    public function getEnvironment(): string
    {
        $val = Setting::getValue(self::KEY_ENVIRONMENT);
        $env = is_string($val) && trim($val) !== ''
            ? strtolower(trim($val))
            : strtolower((string) config('services.vpn.environment', 'sandbox'));

        return in_array($env, ['sandbox', 'live'], true) ? $env : 'sandbox';
    }

    /**
     * Get the provider API base URL without trailing slash.
     */
    public function getBaseUrl(): string
    {
        $val = Setting::getValue(self::KEY_BASE_URL);
        $url = is_string($val) && trim($val) !== ''
            ? trim($val)
            : (string) config('services.vpn.base_url', 'https://api.ddboost.com');

        return rtrim($url, '/');
    }

    /**
     * Retrieve the decrypted provider API key from Admin settings or env fallback.
     */
    public function getApiKey(): ?string
    {
        return $this->getDecryptedSetting(self::KEY_API_KEY, 'services.vpn.api_key');
    }

    /**
     * Retrieve the decrypted provider request signing secret.
     */
    public function getSigningSecret(): ?string
    {
        return $this->getDecryptedSetting(self::KEY_SIGNING_SECRET, 'services.vpn.signing_secret');
    }

    /**
     * Retrieve the decrypted provider webhook signing secret.
     */
    public function getWebhookSecret(): ?string
    {
        return $this->getDecryptedSetting(self::KEY_WEBHOOK_SECRET, 'services.vpn.webhook_secret');
    }

    /**
     * Determine whether an API key is configured.
     */
    public function hasApiKey(): bool
    {
        return $this->getApiKey() !== null;
    }

    /**
     * Determine whether a signing secret is configured.
     */
    public function hasSigningSecret(): bool
    {
        return $this->getSigningSecret() !== null;
    }

    /**
     * Determine whether a webhook secret is configured.
     */
    public function hasWebhookSecret(): bool
    {
        return $this->getWebhookSecret() !== null;
    }

    /**
     * Get the HTTP client timeout in seconds.
     */
    public function getTimeout(): int
    {
        $val = Setting::getValue(self::KEY_TIMEOUT);

        if (is_numeric($val) && (int) $val > 0) {
            return (int) $val;
        }

        return max(5, (int) config('services.vpn.timeout', 25));
    }

    /**
     * Persist updated VPN provider settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(array $data): void
    {
        if (isset($data['driver']) && is_string($data['driver']) && trim($data['driver']) !== '') {
            Setting::setValue(self::KEY_DRIVER, trim($data['driver']));
        }

        if (isset($data['environment']) && in_array($data['environment'], ['sandbox', 'live'], true)) {
            Setting::setValue(self::KEY_ENVIRONMENT, $data['environment']);
        }

        if (isset($data['base_url']) && is_string($data['base_url']) && trim($data['base_url']) !== '') {
            Setting::setValue(self::KEY_BASE_URL, rtrim(trim($data['base_url']), '/'));
        }

        if (isset($data['timeout']) && is_numeric($data['timeout'])) {
            Setting::setValue(self::KEY_TIMEOUT, (string) max(5, min(60, (int) $data['timeout'])));
        }

        if (isset($data['api_key']) && is_string($data['api_key']) && trim($data['api_key']) !== '') {
            Setting::setValue(self::KEY_API_KEY, Crypt::encryptString(trim($data['api_key'])));
        }

        if (isset($data['signing_secret']) && is_string($data['signing_secret']) && trim($data['signing_secret']) !== '') {
            Setting::setValue(self::KEY_SIGNING_SECRET, Crypt::encryptString(trim($data['signing_secret'])));
        }

        if (isset($data['webhook_secret']) && is_string($data['webhook_secret']) && trim($data['webhook_secret']) !== '') {
            Setting::setValue(self::KEY_WEBHOOK_SECRET, Crypt::encryptString(trim($data['webhook_secret'])));
        }
    }

    /**
     * Read and decrypt a stored setting, falling back to config.
     */
    protected function getDecryptedSetting(string $settingKey, string $configKey): ?string
    {
        $stored = Setting::getValue($settingKey);

        if (is_string($stored) && $stored !== '') {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                return $stored;
            }
        }

        $envVal = config($configKey);

        return is_string($envVal) && trim($envVal) !== '' ? trim($envVal) : null;
    }
}
