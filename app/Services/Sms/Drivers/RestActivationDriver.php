<?php

namespace App\Services\Sms\Drivers;

use App\Contracts\SmsProviderContract;
use App\Services\Sms\SmsSettingsService;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RestActivationDriver implements SmsProviderContract
{
    /**
     * Create a new REST v1 + compatible stub SMS activation driver.
     */
    public function __construct(
        protected SmsSettingsService $settings,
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
    public function getBalance(): array
    {
        $apiKey = $this->settings->getApiKey();
        if (! $apiKey) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS provider API key is not configured.',
            ];
        }

        try {
            $response = Http::timeout($this->settings->getTimeout())
                ->acceptJson()
                ->get($this->settings->getLegacyUrl(), [
                    'api_key' => $apiKey,
                    'action' => 'getBalance',
                ]);

            $body = trim($response->body());

            if ($response->successful() && str_starts_with($body, 'ACCESS_BALANCE:')) {
                $amount = (float) substr($body, strlen('ACCESS_BALANCE:'));

                return [
                    'status' => 'success',
                    'balance' => round($amount, 4),
                    'currency' => 'USD',
                ];
            }

            $json = $response->json();
            if (is_array($json) && isset($json['balance'])) {
                return [
                    'status' => 'success',
                    'balance' => round((float) $json['balance'], 4),
                    'currency' => 'USD',
                ];
            }

            return $this->mapErrorResponse($response->status(), $json, $body, 'Unable to retrieve provider balance.');
        } catch (Exception $e) {
            Log::error('SMS provider getBalance failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Could not connect to SMS verification provider.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getCountries(): array
    {
        $apiKey = $this->settings->getApiKey();
        if (! $apiKey) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = Http::timeout($this->settings->getTimeout())
                ->acceptJson()
                ->get($this->settings->getLegacyUrl(), [
                    'api_key' => $apiKey,
                    'action' => 'getCountries',
                ]);

            $json = $response->json();

            if ($response->successful() && is_array($json) && ! isset($json['title'])) {
                $countries = [];
                foreach ($json as $item) {
                    if (! is_array($item) || ! isset($item['id'])) {
                        continue;
                    }

                    $visible = (bool) ($item['visible'] ?? 1);
                    if (! $visible) {
                        continue;
                    }

                    $countries[] = [
                        'id' => (int) $item['id'],
                        'name' => (string) ($item['eng'] ?? $item['name'] ?? 'Country '.$item['id']),
                        'visible' => $visible,
                        'retry' => (bool) ($item['retry'] ?? false),
                    ];
                }

                usort($countries, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

                return [
                    'status' => 'success',
                    'data' => $countries,
                ];
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to fetch supported countries.');
        } catch (Exception $e) {
            Log::error('SMS provider getCountries failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Unable to retrieve countries right now. Please try again shortly.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getServices(?int $countryId = null): array
    {
        $apiKey = $this->settings->getApiKey();
        if (! $apiKey) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $query = [
                'api_key' => $apiKey,
                'action' => 'getServicesList',
                'lang' => 'en',
            ];

            if ($countryId !== null) {
                $query['country'] = $countryId;
            }

            $response = Http::timeout($this->settings->getTimeout())
                ->acceptJson()
                ->get($this->settings->getLegacyUrl(), $query);

            $json = $response->json();

            if ($response->successful() && is_array($json)) {
                $rawServices = $json['services'] ?? (array_is_list($json) ? $json : null);
                if (is_array($rawServices)) {
                    $services = [];
                    foreach ($rawServices as $item) {
                        if (! is_array($item) || empty($item['code'])) {
                            continue;
                        }

                        $services[] = [
                            'code' => (string) $item['code'],
                            'name' => (string) ($item['name'] ?? strtoupper((string) $item['code'])),
                        ];
                    }

                    usort($services, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

                    return [
                        'status' => 'success',
                        'data' => $services,
                    ];
                }
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to fetch SMS services list.');
        } catch (Exception $e) {
            Log::error('SMS provider getServices failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Unable to retrieve services right now. Please try again shortly.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getOffers(array $services = [], array $countries = []): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $query = [];
            if ($services !== []) {
                $query['services'] = implode(',', $services);
            }
            if ($countries !== []) {
                $query['countries'] = implode(',', $countries);
            }

            $response = $client->get($this->restUrl('/activations/offers/sms'), $query);
            $json = $response->json();

            if ($response->successful() && is_array($json) && isset($json['data']) && is_array($json['data'])) {
                return [
                    'status' => 'success',
                    'data' => $json['data'],
                    'meta' => is_array($json['meta'] ?? null) ? $json['meta'] : [],
                ];
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'No live offers found for the selected service or country.');
        } catch (Exception $e) {
            Log::error('SMS provider getOffers failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Unable to retrieve live pricing and stock right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getOperators(string $serviceCode, int $countryId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $url = $this->restUrl("/activations/offers/sms/services/{$serviceCode}/countries/{$countryId}/operators");
            $response = $client->get($url);
            $json = $response->json();

            if ($response->successful() && is_array($json) && isset($json['data'])) {
                return [
                    'status' => 'success',
                    'data' => $json['data'],
                ];
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to retrieve telecom operators.');
        } catch (Exception $e) {
            Log::error('SMS provider getOperators failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Unable to retrieve telecom operators right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function purchaseActivation(
        string $serviceCode,
        int $countryId,
        ?string $operator = null,
        ?float $maxPriceUsd = null,
        ?string $resellerUserId = null,
    ): array {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $payload = [
                'service' => $serviceCode,
                'country' => $countryId,
                'amount' => 1,
                'verificationType' => 'sms',
            ];

            if ($operator !== null && trim($operator) !== '' && strtolower(trim($operator)) !== 'any') {
                $payload['operator'] = trim($operator);
            }

            if ($maxPriceUsd !== null && $maxPriceUsd > 0) {
                $payload['maxPrice'] = round($maxPriceUsd, 4);
            }

            if ($resellerUserId !== null && trim($resellerUserId) !== '') {
                $payload['resellerUserId'] = substr(trim($resellerUserId), 0, 36);
            }

            $response = $client->post($this->restUrl('/activations'), $payload);
            $json = $response->json();

            if ($response->successful() && is_array($json) && isset($json['data']) && is_array($json['data'])) {
                $first = $json['data'][0] ?? $json['data'];
                if (is_array($first) && isset($first['id'], $first['phone'])) {
                    return [
                        'status' => 'success',
                        'activation' => $this->normalizeActivationItem($first),
                    ];
                }
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to provision an SMS number right now.');
        } catch (Exception $e) {
            Log::error('SMS provider purchaseActivation failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Could not connect to SMS activation provider. Please try again.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function fetchActivationOtp(string $providerActivationId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'received' => false,
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = $client->get($this->restUrl("/activations/{$providerActivationId}/otp/last"));
            $json = $response->json();

            if ($response->successful() && is_array($json) && isset($json['data']) && is_array($json['data'])) {
                $item = array_is_list($json['data']) ? ($json['data'][0] ?? null) : $json['data'];
                if (is_array($item)) {
                    $parsed = $this->extractOtpFromItem($item);
                    if ($parsed !== null) {
                        return $parsed;
                    }
                }
            }

            // Fallback 1: check OTP list endpoint in case /otp/last is empty or 404
            $listResponse = $client->get($this->restUrl("/activations/{$providerActivationId}/otp"));
            $listJson = $listResponse->json();

            if ($listResponse->successful() && is_array($listJson) && isset($listJson['data']) && is_array($listJson['data'])) {
                $firstItem = $listJson['data'][0] ?? null;
                if (is_array($firstItem)) {
                    $parsed = $this->extractOtpFromItem($firstItem);
                    if ($parsed !== null) {
                        return $parsed;
                    }
                }
            }

            // Fallback 2: check legacy stub getStatusV2 endpoint (returns `data` per HeroSMS spec, or `sms` on clones)
            $apiKey = $this->settings->getApiKey();
            if ($apiKey) {
                $stubResponse = Http::timeout($this->settings->getTimeout())
                    ->acceptJson()
                    ->get($this->settings->getLegacyUrl(), [
                        'api_key' => $apiKey,
                        'action' => 'getStatusV2',
                        'id' => $providerActivationId,
                    ]);

                $stubJson = $stubResponse->json();
                $stubBody = trim((string) $stubResponse->body());

                if (config('app.debug')) {
                    Log::debug('SMS OTP poll response trace', [
                        'activation_id' => $providerActivationId,
                        'otp_last_status' => $response->status(),
                        'otp_list_status' => $listResponse->status(),
                        'status_v2_status' => $stubResponse->status(),
                        'status_v2_body' => substr($stubBody, 0, 500),
                    ]);
                }

                if ($stubResponse->successful() && is_array($stubJson)) {
                    $candidate = $stubJson['data'] ?? $stubJson['sms'] ?? null;
                    if (is_array($candidate)) {
                        $parsed = $this->extractOtpFromItem($candidate);
                        if ($parsed !== null) {
                            return $parsed;
                        }
                    } elseif (is_string($candidate) && trim($candidate) !== '') {
                        return [
                            'status' => 'success',
                            'received' => true,
                            'sms_code' => trim($candidate),
                            'sms_text' => trim($candidate),
                            'received_at' => now()->toIso8601String(),
                            'phone_from' => null,
                        ];
                    }
                }

                // Fallback 3: check plain-text legacy stub getStatus endpoint ("STATUS_OK:123456" / "STATUS_WAIT_RETRY:123456")
                $statusBody = trim((string) Http::timeout($this->settings->getTimeout())
                    ->get($this->settings->getLegacyUrl(), [
                        'api_key' => $apiKey,
                        'action' => 'getStatus',
                        'id' => $providerActivationId,
                    ])->body());

                if (config('app.debug')) {
                    Log::debug('SMS getStatus poll trace', [
                        'activation_id' => $providerActivationId,
                        'get_status_body' => substr($statusBody, 0, 300),
                    ]);
                }

                foreach (['STATUS_OK:', 'STATUS_WAIT_RETRY:'] as $prefix) {
                    if (str_starts_with($statusBody, $prefix)) {
                        $code = trim(substr($statusBody, strlen($prefix)));
                        if ($code !== '') {
                            return [
                                'status' => 'success',
                                'received' => true,
                                'sms_code' => $code,
                                'sms_text' => $code,
                                'received_at' => now()->toIso8601String(),
                                'phone_from' => null,
                            ];
                        }
                    }
                }

                if ($statusBody === 'STATUS_CANCEL' || $stubBody === 'STATUS_CANCEL') {
                    return [
                        'status' => 'success',
                        'received' => false,
                        'cancelled' => true,
                    ];
                }
            }

            // 404 or waiting status means no SMS has arrived yet
            if ($response->status() === 404 || $response->successful()) {
                return [
                    'status' => 'success',
                    'received' => false,
                ];
            }

            $mapped = $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to check SMS status.');
            $mapped['received'] = false;

            return $mapped;
        } catch (Exception $e) {
            Log::error('SMS provider fetchActivationOtp failed', [
                'activation_id' => $providerActivationId,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'error',
                'received' => false,
                'code' => 'provider_unavailable',
                'message' => 'Could not check OTP status right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function requestAnotherSms(string $providerActivationId): array
    {
        $apiKey = $this->settings->getApiKey();
        if (! $apiKey) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = Http::timeout($this->settings->getTimeout())
                ->acceptJson()
                ->get($this->settings->getLegacyUrl(), [
                    'api_key' => $apiKey,
                    'action' => 'setStatus',
                    'id' => $providerActivationId,
                    'status' => 3,
                ]);

            $body = trim($response->body());
            if ($response->successful() && (str_contains($body, 'ACCESS_RETRY_GET') || str_contains($body, 'ACCESS_READY'))) {
                return [
                    'status' => 'success',
                    'message' => 'Requested another SMS code on the same number.',
                ];
            }

            return $this->mapErrorResponse($response->status(), $response->json(), $body, 'Unable to request another SMS on this number.');
        } catch (Exception $e) {
            Log::error('SMS provider requestAnotherSms failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Could not request another SMS right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function replaceActivation(string $providerActivationId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = $client->post($this->restUrl("/activations/{$providerActivationId}/replace"));
            $json = $response->json();

            if ($response->successful() && is_array($json) && isset($json['data']) && is_array($json['data'])) {
                $first = $json['data'][0] ?? $json['data'];
                if (is_array($first) && isset($first['id'], $first['phone'])) {
                    return [
                        'status' => 'success',
                        'activation' => $this->normalizeActivationItem($first),
                    ];
                }
            }

            return $this->mapErrorResponse($response->status(), $json, $response->body(), 'Unable to replace phone number for this activation.');
        } catch (Exception $e) {
            Log::error('SMS provider replaceActivation failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Could not replace phone number right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function finishActivation(string $providerActivationId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = $client->post($this->restUrl("/activations/{$providerActivationId}/finish"));

            if ($response->successful()) {
                return [
                    'status' => 'success',
                    'message' => 'Activation completed successfully.',
                ];
            }

            return $this->mapErrorResponse($response->status(), $response->json(), $response->body(), 'Unable to mark activation as finished.');
        } catch (Exception $e) {
            Log::error('SMS provider finishActivation failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'code' => 'provider_unavailable',
                'message' => 'Could not finish activation right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function cancelActivation(string $providerActivationId): array
    {
        $client = $this->restClient();
        if (! $client) {
            return [
                'status' => 'error',
                'cancelled' => false,
                'code' => 'provider_not_configured',
                'message' => 'SMS verification service is not configured yet.',
            ];
        }

        try {
            $response = $client->delete($this->restUrl("/activations/{$providerActivationId}"));

            if ($response->status() === 204 || $response->successful()) {
                return [
                    'status' => 'success',
                    'cancelled' => true,
                    'message' => 'Activation cancelled and refunded.',
                ];
            }

            $json = $response->json();
            $mapped = $this->mapErrorResponse($response->status(), $json, $response->body(), 'Activation cannot be cancelled right now.');
            $mapped['cancelled'] = false;

            if (is_array($json) && isset($json['info']['minActivationTime'])) {
                $mapped['retry_after_seconds'] = (int) $json['info']['minActivationTime'];
            }

            return $mapped;
        } catch (Exception $e) {
            Log::error('SMS provider cancelActivation failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'error',
                'cancelled' => false,
                'code' => 'provider_unavailable',
                'message' => 'Could not cancel activation right now.',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function parseIncomingWebhook(array $payload): ?array
    {
        $activationId = $payload['activationId'] ?? $payload['activation_id'] ?? $payload['id'] ?? null;
        if ($activationId === null || $activationId === '') {
            return null;
        }

        $code = $payload['code'] ?? $payload['smsCode'] ?? $payload['otp'] ?? null;
        $text = $payload['text'] ?? $payload['smsText'] ?? $payload['message'] ?? null;
        $phoneFrom = $payload['phoneFrom'] ?? $payload['phone_from'] ?? null;
        $receivedAt = $payload['receivedAt'] ?? $payload['received_at'] ?? null;

        return [
            'provider_activation_id' => (string) $activationId,
            'sms_code' => $code !== null && trim((string) $code) !== '' ? trim((string) $code) : null,
            'sms_text' => $text !== null && trim((string) $text) !== '' ? trim((string) $text) : null,
            'phone_from' => $phoneFrom !== null && trim((string) $phoneFrom) !== '' ? trim((string) $phoneFrom) : null,
            'received_at' => $receivedAt !== null && trim((string) $receivedAt) !== '' ? trim((string) $receivedAt) : null,
        ];
    }

    /**
     * Build an authenticated HTTP client for REST v1 calls.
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
                'Authorization' => 'ApiKey '.$apiKey,
            ]);
    }

    /**
     * Build a full REST v1 endpoint URL.
     */
    protected function restUrl(string $path): string
    {
        return $this->settings->getBaseUrl().'/'.ltrim($path, '/');
    }

    /**
     * Extract a normalized OTP payload from a provider OTP item if present.
     *
     * @param  array<string, mixed>  $item
     * @return array{status: string, received: true, sms_code: ?string, sms_text: ?string, received_at: ?string, phone_from: ?string}|null
     */
    protected function extractOtpFromItem(array $item): ?array
    {
        $rawCode = $item['smsCode'] ?? $item['code'] ?? null;
        $rawText = $item['smsText'] ?? $item['text'] ?? null;

        $code = $rawCode !== null && trim((string) $rawCode) !== '' ? trim((string) $rawCode) : null;
        $text = $rawText !== null && trim((string) $rawText) !== '' ? trim((string) $rawText) : null;

        if ($code === null && $text === null) {
            return null;
        }

        return [
            'status' => 'success',
            'received' => true,
            'sms_code' => $code,
            'sms_text' => $text,
            'received_at' => isset($item['receivedAt'])
                ? (string) $item['receivedAt']
                : (isset($item['dateTime']) ? (string) $item['dateTime'] : (isset($item['date']) ? (string) $item['date'] : null)),
            'phone_from' => isset($item['phoneFrom']) ? (string) $item['phoneFrom'] : null,
        ];
    }

    /**
     * Normalize an upstream activation payload into our provider-agnostic format.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function normalizeActivationItem(array $item): array
    {
        return [
            'provider_activation_id' => (string) ($item['id'] ?? $item['activationId'] ?? ''),
            'phone_number' => (string) ($item['phone'] ?? $item['phoneNumber'] ?? ''),
            'service_code' => (string) ($item['service'] ?? $item['serviceCode'] ?? ''),
            'country_id' => (int) ($item['country'] ?? $item['countryCode'] ?? 0),
            'country_phone_code' => isset($item['countryPhoneCode']) ? (string) $item['countryPhoneCode'] : null,
            'operator' => isset($item['operator']) ? (string) $item['operator'] : (isset($item['activationOperator']) ? (string) $item['activationOperator'] : null),
            'cost_usd' => (float) ($item['price'] ?? $item['activationCost'] ?? 0),
            'can_resend_sms' => (bool) ($item['canGetAnotherSms'] ?? false),
            'expires_at' => isset($item['expiredAt']) ? (string) $item['expiredAt'] : (isset($item['activationEndTime']) ? (string) $item['activationEndTime'] : null),
            'raw_status' => $item['status'] ?? null,
        ];
    }

    /**
     * Map upstream error payloads into safe internal error codes and messages.
     *
     * @return array{status: string, code: string, message: string}
     */
    protected function mapErrorResponse(int $httpStatus, mixed $json, string $rawBody, string $fallbackMessage): array
    {
        $title = is_array($json) ? strtoupper((string) ($json['title'] ?? $json['error'] ?? '')) : strtoupper(trim($rawBody));
        $details = is_array($json) ? trim((string) ($json['details'] ?? $json['message'] ?? '')) : '';

        Log::warning('SMS provider error response', [
            'http_status' => $httpStatus,
            'title' => $title,
            'details' => $details,
            'body' => mb_substr($rawBody, 0, 500),
        ]);

        return match (true) {
            str_contains($title, 'NO_NUMBERS') || str_contains($title, 'NO_ACTIVATIONS') => [
                'status' => 'error',
                'code' => 'no_numbers_available',
                'message' => 'No numbers are currently available for this service and country. Please try another country or retry shortly.',
            ],
            str_contains($title, 'NO_BALANCE') => [
                'status' => 'error',
                'code' => 'provider_insufficient_balance',
                'message' => 'SMS verification service is temporarily unavailable due to upstream capacity. Please try again later.',
            ],
            str_contains($title, 'BAD_KEY') || str_contains($title, 'NO_KEY') || $httpStatus === 401 => [
                'status' => 'error',
                'code' => 'provider_auth_failed',
                'message' => 'SMS provider authentication failed. Please contact support.',
            ],
            str_contains($title, 'EARLY_CANCEL_DENIED') => [
                'status' => 'error',
                'code' => 'early_cancel_denied',
                'message' => 'This number cannot be cancelled immediately after purchase. Please wait a couple of minutes before cancelling.',
            ],
            str_contains($title, 'OTP_RECEIVED') || str_contains($title, 'NEW_OTP_RECEIVED') => [
                'status' => 'error',
                'code' => 'otp_already_received',
                'message' => 'An OTP has already been received on this number, so it cannot be cancelled.',
            ],
            str_contains($title, 'FREE_CANCELLATION_EXPIRED') => [
                'status' => 'error',
                'code' => 'cancellation_window_expired',
                'message' => 'The cancellation window for this activation has expired.',
            ],
            str_contains($title, 'BANNED') => [
                'status' => 'error',
                'code' => 'service_temporarily_restricted',
                'message' => 'This service/country route is temporarily paused. Please try another route.',
            ],
            str_contains($title, 'RATE_LIMIT') || str_contains($title, 'THREADS_REACHED') || $httpStatus === 429 => [
                'status' => 'error',
                'code' => 'provider_rate_limited',
                'message' => 'High demand on this service right now. Please wait a few seconds and retry.',
            ],
            str_contains($title, 'WRONG_SERVICE') || str_contains($title, 'BAD_SERVICE') => [
                'status' => 'error',
                'code' => 'invalid_service',
                'message' => 'The selected SMS verification service is invalid or unsupported.',
            ],
            str_contains($title, 'WRONG_COUNTRY') => [
                'status' => 'error',
                'code' => 'invalid_country',
                'message' => 'The selected country is invalid or unsupported.',
            ],
            str_contains($title, 'OPERATOR') => [
                'status' => 'error',
                'code' => 'invalid_operator',
                'message' => 'The selected telecom operator is unavailable for this route. Please select Any Operator.',
            ],
            str_contains($title, 'MAX_PRICE') || str_contains($title, 'WRONG_MAX_PRICE') => [
                'status' => 'error',
                'code' => 'price_changed',
                'message' => is_array($json) && isset($json['info']['min']) && is_numeric($json['info']['min'])
                    ? 'The number price changed upstream (min $'.number_format((float) $json['info']['min'], 4).'). Please refresh offers and try again.'
                    : 'The number price changed upstream. Please refresh offers and try again.',
            ],
            str_contains($title, 'ACTIVATION_NOT_ACTIVE') => [
                'status' => 'error',
                'code' => 'activation_not_active',
                'message' => 'This SMS activation is no longer active.',
            ],
            str_contains($title, 'NOT_FOUND') || str_contains($title, 'NO_ACTIVATION') => [
                'status' => 'error',
                'code' => 'activation_not_found',
                'message' => 'Activation record was not found upstream.',
            ],
            default => [
                'status' => 'error',
                'code' => 'provider_error',
                'message' => $details !== '' ? "{$fallbackMessage} ({$details})" : $fallbackMessage,
            ],
        };
    }
}
