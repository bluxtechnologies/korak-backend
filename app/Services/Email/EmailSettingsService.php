<?php

namespace App\Services\Email;

use App\Models\Setting;
use App\Services\Sms\SmsSettingsService;
use App\Services\Vpn\VpnSettingsService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class EmailSettingsService
{
    public const KEY_DRIVER = 'email_provider_driver';

    public const KEY_BASE_URL = 'email_provider_base_url';

    public const KEY_API_KEY = 'email_provider_api_key';

    public const KEY_FX_RATE = 'email_fx_rate';

    public const KEY_MARKUP_PERCENT = 'email_markup_percent';

    public const KEY_FLAT_FEE_NGN = 'email_flat_fee_ngn';

    public const KEY_MIN_PRICE_NGN = 'email_min_price_ngn';

    public const KEY_TIMEOUT = 'email_provider_timeout';

    /**
     * Create a new EmailSettingsService instance.
     */
    public function __construct(
        protected SmsSettingsService $smsSettings,
        protected VpnSettingsService $vpnSettings,
    ) {}

    /**
     * Get the active email provider driver identifier.
     */
    public function getDriver(): string
    {
        $val = Setting::getValue(self::KEY_DRIVER);

        return is_string($val) && trim($val) !== ''
            ? trim($val)
            : $this->smsSettings->getDriver();
    }

    /**
     * Get the provider environment ('sandbox' or 'live') for aggregator drivers.
     */
    public function getEnvironment(): string
    {
        return $this->vpnSettings->getEnvironment();
    }

    /**
     * Get the REST API base URL without trailing slash.
     */
    public function getBaseUrl(): string
    {
        $val = Setting::getValue(self::KEY_BASE_URL);
        if (is_string($val) && trim($val) !== '') {
            return rtrim(trim($val), '/');
        }

        if ($this->getDriver() === 'aggregator_v1') {
            return $this->vpnSettings->getBaseUrl();
        }

        return $this->smsSettings->getBaseUrl();
    }

    /**
     * Retrieve the decrypted API key (falls back to shared VPN/DDBoost or SMS key if not overridden).
     */
    public function getApiKey(): ?string
    {
        $stored = Setting::getValue(self::KEY_API_KEY);
        if (is_string($stored) && trim($stored) !== '') {
            try {
                $decrypted = Crypt::decryptString($stored);
                if (trim($decrypted) !== '') {
                    return trim($decrypted);
                }
            } catch (Throwable) {
                return trim($stored);
            }
        }

        if ($this->getDriver() === 'aggregator_v1') {
            return $this->vpnSettings->getApiKey();
        }

        return $this->smsSettings->getApiKey();
    }

    /**
     * Retrieve the request signing secret (shared with VPN/DDBoost for aggregator_v1).
     */
    public function getSigningSecret(): ?string
    {
        return $this->vpnSettings->getSigningSecret();
    }

    /**
     * Determine whether an email-specific override API key is saved.
     */
    public function hasDedicatedApiKey(): bool
    {
        $stored = Setting::getValue(self::KEY_API_KEY);

        return is_string($stored) && trim($stored) !== '';
    }

    /**
     * Determine whether any usable API key is configured (dedicated or shared).
     */
    public function hasApiKey(): bool
    {
        return $this->getApiKey() !== null;
    }

    /**
     * Get USD to NGN conversion rate (defaults to SMS FX rate if not overridden).
     */
    public function getFxRate(): float
    {
        $val = Setting::getValue(self::KEY_FX_RATE);
        if (is_numeric($val) && (float) $val > 0) {
            return (float) $val;
        }

        return $this->smsSettings->getFxRate();
    }

    /**
     * Get percentage markup applied on top of converted NGN cost.
     */
    public function getMarkupPercent(): float
    {
        $val = Setting::getValue(self::KEY_MARKUP_PERCENT);
        if (is_numeric($val) && (float) $val >= 0) {
            return (float) $val;
        }

        return $this->smsSettings->getMarkupPercent();
    }

    /**
     * Get flat fee in NGN added after percentage markup.
     */
    public function getFlatFeeNgn(): float
    {
        $val = Setting::getValue(self::KEY_FLAT_FEE_NGN);
        if (is_numeric($val) && (float) $val >= 0) {
            return (float) $val;
        }

        return 0.0;
    }

    /**
     * Get minimum customer price in NGN per email activation.
     */
    public function getMinPriceNgn(): float
    {
        $val = Setting::getValue(self::KEY_MIN_PRICE_NGN);
        if (is_numeric($val) && (float) $val >= 0) {
            return (float) $val;
        }

        return 50.0;
    }

    /**
     * Get HTTP client timeout in seconds.
     */
    public function getTimeout(): int
    {
        $val = Setting::getValue(self::KEY_TIMEOUT);
        if (is_numeric($val) && (int) $val > 0) {
            return (int) $val;
        }

        return $this->smsSettings->getTimeout();
    }

    /**
     * Convert provider USD cost to customer NGN amount in kobo.
     */
    public function convertUsdToKobo(float $usdCost): int
    {
        $baseNgn = max(0.0, $usdCost) * $this->getFxRate();
        $markedUpNgn = $baseNgn * (1 + ($this->getMarkupPercent() / 100)) + $this->getFlatFeeNgn();
        $finalNgn = max($this->getMinPriceNgn(), $markedUpNgn);

        return (int) (ceil($finalNgn) * 100);
    }

    /**
     * Convert provider NGN cost (for NGN-native gateways like DDBoost) to customer NGN amount in kobo.
     */
    public function convertNgnToKobo(float $ngnCost): int
    {
        $baseNgn = max(0.0, $ngnCost);
        $markedUpNgn = $baseNgn * (1 + ($this->getMarkupPercent() / 100)) + $this->getFlatFeeNgn();
        $finalNgn = max($this->getMinPriceNgn(), $markedUpNgn);

        return (int) (ceil($finalNgn) * 100);
    }

    /**
     * Persist admin email provider settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(array $data): void
    {
        if (array_key_exists('driver', $data)) {
            Setting::setValue(self::KEY_DRIVER, trim((string) $data['driver']), 'string', 'email');
        }

        if (array_key_exists('base_url', $data)) {
            $baseUrl = trim((string) ($data['base_url'] ?? ''));
            Setting::setValue(self::KEY_BASE_URL, $baseUrl !== '' ? rtrim($baseUrl, '/') : '', 'string', 'email');
        }

        if (! empty($data['api_key'])) {
            Setting::setValue(self::KEY_API_KEY, Crypt::encryptString(trim((string) $data['api_key'])), 'encrypted', 'email');
        } elseif (! empty($data['clear_api_key'])) {
            Setting::setValue(self::KEY_API_KEY, '', 'string', 'email');
        }

        if (array_key_exists('fx_rate', $data) && $data['fx_rate'] !== null && $data['fx_rate'] !== '') {
            Setting::setValue(self::KEY_FX_RATE, (string) $data['fx_rate'], 'float', 'email');
        }

        if (array_key_exists('markup_percent', $data) && $data['markup_percent'] !== null && $data['markup_percent'] !== '') {
            Setting::setValue(self::KEY_MARKUP_PERCENT, (string) $data['markup_percent'], 'float', 'email');
        }

        if (array_key_exists('flat_fee_ngn', $data) && $data['flat_fee_ngn'] !== null && $data['flat_fee_ngn'] !== '') {
            Setting::setValue(self::KEY_FLAT_FEE_NGN, (string) $data['flat_fee_ngn'], 'float', 'email');
        }

        if (array_key_exists('min_price_ngn', $data) && $data['min_price_ngn'] !== null && $data['min_price_ngn'] !== '') {
            Setting::setValue(self::KEY_MIN_PRICE_NGN, (string) $data['min_price_ngn'], 'float', 'email');
        }

        if (array_key_exists('timeout', $data) && $data['timeout'] !== null && $data['timeout'] !== '') {
            Setting::setValue(self::KEY_TIMEOUT, (string) (int) $data['timeout'], 'integer', 'email');
        }
    }

    /**
     * Return safe summary of email configuration for Admin UI rendering.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'driver' => $this->getDriver(),
            'base_url' => $this->getBaseUrl(),
            'has_api_key' => $this->hasApiKey(),
            'has_dedicated_api_key' => $this->hasDedicatedApiKey(),
            'fx_rate' => $this->getFxRate(),
            'markup_percent' => $this->getMarkupPercent(),
            'flat_fee_ngn' => $this->getFlatFeeNgn(),
            'min_price_ngn' => $this->getMinPriceNgn(),
            'timeout' => $this->getTimeout(),
        ];
    }
}
