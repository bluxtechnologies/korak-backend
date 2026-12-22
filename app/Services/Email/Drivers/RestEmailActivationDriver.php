<?php

namespace App\Services\Email\Drivers;

use App\Contracts\EmailProviderContract;
use App\Services\Email\EmailSettingsService;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RestEmailActivationDriver implements EmailProviderContract
{
    /**
     * Create a new REST v1 disposable email activation driver.
     */
    public function __construct(
        protected EmailSettingsService $settings,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function driverKey(): string
    {
        return 'rest_v1';
    }

    /**
     * {@inheritdoc}
     */
    public function getDomains(string $site): array
    {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        try {
            $response = $client->get($this->settings->getBaseUrl().'/emails/domains', [
                'site' => $site,
            ]);

            if (! $response->successful()) {
                return $this->mapHttpError($response->json() ?? [], $response->status(), 'Failed to retrieve available email domains.');
            }

            $rows = $response->json('data') ?? [];
            $domains = [];

            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (! is_array($row) || empty($row['name'])) {
                        continue;
                    }

                    $domains[] = [
                        'name' => (string) $row['name'],
                        'cost' => (float) ($row['cost'] ?? 0),
                        'count' => (int) ($row['count'] ?? 0),
                    ];
                }
            }

            return [
                'status' => 'success',
                'data' => $domains,
            ];
        } catch (Exception $e) {
            Log::error('Email driver getDomains exception', ['message' => $e->getMessage(), 'site' => $site]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function purchaseEmail(
        string $site,
        string $domain,
        ?float $maxPriceUsd = null,
    ): array {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        $payload = [
            'site' => $site,
            'domain' => $domain,
        ];

        if ($maxPriceUsd !== null && $maxPriceUsd > 0) {
            $payload['maxPrice'] = $maxPriceUsd;
        }

        try {
            $response = $client->post($this->settings->getBaseUrl().'/emails', $payload);

            if (! $response->successful()) {
                return $this->mapHttpError($response->json() ?? [], $response->status(), 'Unable to purchase disposable email.');
            }

            $data = $response->json('data');
            if (! is_array($data) || empty($data['id'])) {
                return [
                    'status' => 'error',
                    'code' => 'provider_invalid_response',
                    'message' => 'Email provider returned an invalid activation payload.',
                ];
            }

            return [
                'status' => 'success',
                'activation' => $this->normalizeActivation($data, $site),
            ];
        } catch (Exception $e) {
            Log::error('Email driver purchaseEmail exception', ['message' => $e->getMessage(), 'site' => $site, 'domain' => $domain]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function purchaseBatch(
        string $site,
        string $domain,
        int $count,
        ?float $maxPriceUsd = null,
    ): array {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        $payload = [
            'site' => $site,
            'domain' => $domain,
            'count' => $count,
        ];

        if ($maxPriceUsd !== null && $maxPriceUsd > 0) {
            $payload['maxPrice'] = $maxPriceUsd;
        }

        try {
            $response = $client->post($this->settings->getBaseUrl().'/emails/batch', $payload);

            if (! $response->successful()) {
                return $this->mapHttpError($response->json() ?? [], $response->status(), 'Unable to purchase bulk disposable emails.');
            }

            $rows = $response->json('data');
            if (! is_array($rows) || $rows === []) {
                return [
                    'status' => 'error',
                    'code' => 'provider_invalid_response',
                    'message' => 'Email provider returned an empty batch payload.',
                ];
            }

            $activations = [];
            foreach ($rows as $row) {
                if (is_array($row) && ! empty($row['id'])) {
                    $activations[] = $this->normalizeActivation($row, $site);
                }
            }

            if ($activations === []) {
                return [
                    'status' => 'error',
                    'code' => 'provider_invalid_response',
                    'message' => 'Email provider did not return valid email activations.',
                ];
            }

            return [
                'status' => 'success',
                'activations' => $activations,
            ];
        } catch (Exception $e) {
            Log::error('Email driver purchaseBatch exception', [
                'message' => $e->getMessage(),
                'site' => $site,
                'domain' => $domain,
                'count' => $count,
            ]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getEmailStatus(string $providerEmailId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        try {
            $response = $client->get($this->settings->getBaseUrl().'/emails/'.urlencode($providerEmailId));

            if (! $response->successful()) {
                return $this->mapHttpError($response->json() ?? [], $response->status(), 'Unable to check email activation status.');
            }

            $data = $response->json('data');
            if (! is_array($data) || empty($data['id'])) {
                return [
                    'status' => 'error',
                    'code' => 'provider_invalid_response',
                    'message' => 'Email provider returned an invalid status payload.',
                ];
            }

            return [
                'status' => 'success',
                'activation' => $this->normalizeActivation($data),
            ];
        } catch (Exception $e) {
            Log::error('Email driver getEmailStatus exception', [
                'message' => $e->getMessage(),
                'provider_email_id' => $providerEmailId,
            ]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function reorderEmail(string $providerEmailId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        try {
            $response = $client->post($this->settings->getBaseUrl().'/emails/'.urlencode($providerEmailId).'/reorder');

            if (! $response->successful()) {
                return $this->mapHttpError($response->json() ?? [], $response->status(), 'Unable to reorder email activation.');
            }

            $data = $response->json('data');
            if (! is_array($data) || empty($data['id'])) {
                return [
                    'status' => 'error',
                    'code' => 'provider_invalid_response',
                    'message' => 'Email provider returned an invalid reorder payload.',
                ];
            }

            return [
                'status' => 'success',
                'activation' => $this->normalizeActivation($data),
            ];
        } catch (Exception $e) {
            Log::error('Email driver reorderEmail exception', [
                'message' => $e->getMessage(),
                'provider_email_id' => $providerEmailId,
            ]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function cancelEmail(string $providerEmailId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return $this->notConfiguredError();
        }

        try {
            $response = $client->delete($this->settings->getBaseUrl().'/emails/'.urlencode($providerEmailId));

            if ($response->successful()) {
                return ['status' => 'success'];
            }

            return $this->mapHttpError($response->json() ?? [], $response->status(), 'Unable to cancel email activation.');
        } catch (Exception $e) {
            Log::error('Email driver cancelEmail exception', [
                'message' => $e->getMessage(),
                'provider_email_id' => $providerEmailId,
            ]);

            return [
                'status' => 'error',
                'code' => 'provider_connection_error',
                'message' => 'Could not connect to email activation provider.',
            ];
        }
    }

    /**
     * Build an authenticated HTTP client for the REST v1 gateway.
     */
    protected function restClient(): ?PendingRequest
    {
        $apiKey = $this->settings->getApiKey();
        if (! $apiKey) {
            return null;
        }

        return Http::timeout($this->settings->getTimeout())
            ->acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type' => 'application/json',
            ]);
    }

    /**
     * Normalize an upstream EmailActivation payload into our internal structure.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     provider_email_id: string,
     *     site: string,
     *     email: string,
     *     provider_status: string,
     *     value: ?string,
     *     message_text: ?string,
     *     cost_usd: float,
     *     currency: string,
     *     created_at: ?string
     * }
     */
    protected function normalizeActivation(array $data, string $fallbackSite = ''): array
    {
        return [
            'provider_email_id' => (string) ($data['id'] ?? ''),
            'site' => (string) ($data['site'] ?? $fallbackSite),
            'email' => (string) ($data['email'] ?? ''),
            'provider_status' => strtoupper((string) ($data['status'] ?? 'WAIT')),
            'value' => isset($data['value']) && $data['value'] !== '' ? (string) $data['value'] : null,
            'message_text' => isset($data['message']) && $data['message'] !== '' ? (string) $data['message'] : null,
            'cost_usd' => (float) ($data['cost'] ?? 0),
            'currency' => (string) ($data['currency'] ?? 'USD'),
            'created_at' => isset($data['date']) ? (string) $data['date'] : null,
        ];
    }

    /**
     * Map an upstream HTTP error response to a uniform error structure.
     *
     * @param  array<string, mixed>  $body
     * @return array{status: string, code: string, message: string}
     */
    protected function mapHttpError(array $body, int $httpStatus, string $defaultMessage): array
    {
        $message = (string) ($body['message'] ?? $body['error'] ?? $defaultMessage);
        $code = (string) ($body['code'] ?? match ($httpStatus) {
            400 => 'provider_bad_request',
            401 => 'provider_unauthorized',
            404 => 'provider_not_found',
            409 => 'provider_conflict',
            422 => 'provider_validation_error',
            default => 'provider_error',
        });

        return [
            'status' => 'error',
            'code' => $code,
            'message' => $message,
        ];
    }

    /**
     * Return a standard unconfigured provider error.
     *
     * @return array{status: string, code: string, message: string}
     */
    protected function notConfiguredError(): array
    {
        return [
            'status' => 'error',
            'code' => 'provider_not_configured',
            'message' => 'Email activation provider API key is not configured.',
        ];
    }
}
