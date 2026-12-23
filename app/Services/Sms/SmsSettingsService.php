<?php

namespace App\Services\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SmsSettingsService
{
    public const KEY_DRIVER = 'sms_provider_driver';

    public const KEY_BASE_URL = 'sms_provider_base_url';

    public const KEY_LEGACY_URL = 'sms_provider_legacy_url';

    public const KEY_API_KEY = 'sms_provider_api_key';

    public const KEY_WEBHOOK_IPS = 'sms_provider_webhook_ips';

    public const KEY_WEBHOOK_SECRET = 'sms_provider_webhook_secret';

    public const KEY_FX_RATE = 'sms_fx_rate';

    public const KEY_MARKUP_PERCENT = 'sms_markup_percent';

    public const KEY_FLAT_FEE_NGN = 'sms_flat_fee_ngn';

    public const KEY_MIN_PRICE_NGN = 'sms_min_price_ngn';

    public const KEY_TIMEOUT = 'sms_provider_timeout';

    /**
     * Get the active driver identifier.
     */
    public function getDriver(): string
    {
        $val = Setting::getValue(self::KEY_DRIVER);

        return is_string($val) && trim($val) !== ''
            ? trim($val)
            : (string) config('services.sms.driver', 'rest_v1');
    }

    /**
     * Get the primary REST API base URL without trailing slash.
     */
    public function getBaseUrl(): string
    {
        $val = Setting::getValue(self::KEY_BASE_URL);
        $url = is_string($val) && trim($val) !== ''
            ? trim($val)
            : (string) config('services.sms.base_url', 'https://hero-sms.com/api/v1');

        return rtrim($url, '/');
    }

    /**
     * Get the compatible stub URL (countries, services, balance).
     */
    public function getLegacyUrl(): string
    {
        $val = Setting::getValue(self::KEY_LEGACY_URL);

        return is_string($val) && trim($val) !== ''
            ? trim($val)
            : (string) config('services.sms.legacy_url', 'https://hero-sms.com/stubs/handler_api.php');
    }

    /**
     * Retrieve the decrypted provider API key from Admin settings or env fallback.
     */
    public function getApiKey(): ?string
    {
        $stored = Setting::getValue(self::KEY_API_KEY);

        if (is_string($stored) && $stored !== '') {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                return $stored;
            }
        }

        $envKey = config('services.sms.api_key');

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    /**
     * Determine whether an API key is configured.
     */
    public function hasApiKey(): bool
    {
        return filled($this->getApiKey());
    }

    /**
     * Return a masked representation of the configured API key for UI display.
     */
    public function getMaskedApiKey(): ?string
    {
        $key = $this->getApiKey();
        if (! $key) {
            return null;
        }

        $len = strlen($key);
        if ($len <= 6) {
            return str_repeat('•', $len);
        }

        return str_repeat('•', min(16, $len - 4)).substr($key, -4);
    }

    /**
     * Retrieve whitelisted source IP addresses for incoming SMS webhooks.
     *
     * @return list<string>
     */
    public function getAllowedWebhookIps(): array
    {
        $stored = Setting::getValue(self::KEY_WEBHOOK_IPS);

        if (is_string($stored)) {
            return array_values(array_filter(array_map('trim', explode(',', $stored))));
        }

        if (is_array($stored)) {
            return array_values(array_filter(array_map('strval', $stored)));
        }

        /** @var list<string> $ips */
        $ips = config('services.sms.allowed_webhook_ips', []);

        return $ips;
    }

    /**
     * Retrieve the optional shared secret used by a Cloudflare Worker / webhook relay.
     */
    public function getWebhookSecret(): ?string
    {
        $stored = Setting::getValue(self::KEY_WEBHOOK_SECRET);

        if (is_string($stored) && trim($stored) !== '') {
            try {
                $decrypted = Crypt::decryptString($stored);

                return trim($decrypted) !== '' ? trim($decrypted) : null;
            } catch (Throwable) {
                return trim($stored) !== '' ? trim($stored) : null;
            }
        }

        $envSecret = config('services.sms.webhook_secret');

        return is_string($envSecret) && trim($envSecret) !== '' ? trim($envSecret) : null;
    }

    /**
     * Determine whether a webhook relay secret is configured.
     */
    public function hasWebhookSecret(): bool
    {
        return filled($this->getWebhookSecret());
    }

    /**
     * Get the configured USD to NGN exchange rate.
     */
    public function getFxRate(): float
    {
        $val = Setting::getValue(self::KEY_FX_RATE);

        return is_numeric($val) && (float) $val > 0
            ? (float) $val
            : (float) config('services.sms.fx_rate', 1600);
    }

    /**
     * Get the configured markup percentage applied over provider cost.
     */
    public function getMarkupPercent(): float
    {
        $val = Setting::getValue(self::KEY_MARKUP_PERCENT);

        return is_numeric($val) && (float) $val >= 0
            ? (float) $val
            : (float) config('services.sms.markup_percent', 25);
    }

    /**
     * Get the optional flat NGN fee added per activation.
     */
    public function getFlatFeeNgn(): float
    {
        $val = Setting::getValue(self::KEY_FLAT_FEE_NGN);

        return is_numeric($val) && (float) $val >= 0
            ? (float) $val
            : (float) config('services.sms.flat_fee_ngn', 0);
    }

    /**
     * Get the minimum selling price in NGN per activation.
     */
    public function getMinPriceNgn(): float
    {
        $val = Setting::getValue(self::KEY_MIN_PRICE_NGN);

        return is_numeric($val) && (float) $val >= 0
            ? (float) $val
            : (float) config('services.sms.min_price_ngn', 100);
    }

    /**
     * Get HTTP request timeout in seconds.
     */
    public function getTimeout(): int
    {
        $val = Setting::getValue(self::KEY_TIMEOUT);

        return is_numeric($val) && (int) $val > 0
            ? (int) $val
            : (int) config('services.sms.timeout', 25);
    }

    /**
     * Convert provider USD cost into customer selling price in NGN integer kobo.
     */
    public function calculateCustomerPriceKobo(float $providerCostUsd): int
    {
        $fxRate = $this->getFxRate();
        $markupPercent = $this->getMarkupPercent();
        $flatFeeNgn = $this->getFlatFeeNgn();
        $minPriceNgn = $this->getMinPriceNgn();

        $baseNgn = $providerCostUsd * $fxRate;
        $withMarkupNgn = ($baseNgn * (1 + ($markupPercent / 100))) + $flatFeeNgn;
        $finalNgn = max($withMarkupNgn, $minPriceNgn);

        // Round up to nearest Naira for clean customer-facing pricing, then convert to kobo
        $roundedNgn = (int) ceil($finalNgn);

        return max(100, $roundedNgn * 100);
    }

    /**
     * Persist updated SMS provider & pricing configuration from the Admin UI.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateFromAdmin(array $data): void
    {
        Setting::setValue(self::KEY_DRIVER, (string) $data['driver']);
        Setting::setValue(self::KEY_BASE_URL, rtrim((string) $data['base_url'], '/'));
        Setting::setValue(self::KEY_LEGACY_URL, trim((string) $data['legacy_url']));
        Setting::setValue(self::KEY_WEBHOOK_IPS, trim((string) ($data['webhook_ips'] ?? '')));
        Setting::setValue(self::KEY_FX_RATE, (float) $data['fx_rate']);
        Setting::setValue(self::KEY_MARKUP_PERCENT, (float) $data['markup_percent']);
        Setting::setValue(self::KEY_FLAT_FEE_NGN, (float) ($data['flat_fee_ngn'] ?? 0));
        Setting::setValue(self::KEY_MIN_PRICE_NGN, (float) ($data['min_price_ngn'] ?? 0));
        Setting::setValue(self::KEY_TIMEOUT, (int) ($data['timeout'] ?? 25));

        if (! empty($data['api_key']) && is_string($data['api_key'])) {
            Setting::setValue(self::KEY_API_KEY, Crypt::encryptString(trim($data['api_key'])));
        }

        if (! empty($data['clear_webhook_secret'])) {
            Setting::setValue(self::KEY_WEBHOOK_SECRET, '');
        } elseif (! empty($data['webhook_secret']) && is_string($data['webhook_secret'])) {
            Setting::setValue(self::KEY_WEBHOOK_SECRET, Crypt::encryptString(trim($data['webhook_secret'])));
        }
    }

    /**
     * Return a safe summary array for Admin display (no unmasked secret).
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'driver' => $this->getDriver(),
            'base_url' => $this->getBaseUrl(),
            'legacy_url' => $this->getLegacyUrl(),
            'has_api_key' => $this->hasApiKey(),
            'masked_api_key' => $this->getMaskedApiKey(),
            'webhook_ips' => implode(', ', $this->getAllowedWebhookIps()),
            'has_webhook_secret' => $this->hasWebhookSecret(),
            'fx_rate' => $this->getFxRate(),
            'markup_percent' => $this->getMarkupPercent(),
            'flat_fee_ngn' => $this->getFlatFeeNgn(),
            'min_price_ngn' => $this->getMinPriceNgn(),
            'timeout' => $this->getTimeout(),
        ];
    }
}
