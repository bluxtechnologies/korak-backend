<?php

namespace App\Services\Vpn\Drivers;

use App\Contracts\VpnProviderContract;
use App\Services\Vpn\VpnSettingsService;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class AggregatorV1Driver implements VpnProviderContract
{
    /**
     * Create a new AggregatorV1Driver instance.
     */
    public function __construct(
        protected VpnSettingsService $settings,
    ) {}

    /**
     * Get the unique driver identifier.
     */
    public function driverName(): string
    {
        return 'aggregator_v1';
    }

    /**
     * Test connectivity and key validity against the provider.
     *
     * @return array{ok: bool, environment?: string, maintenance?: bool, message?: string}
     */
    public function ping(): array
    {
        $response = $this->send('GET', '/v1/ping');

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => (string) ($response['error_message'] ?? 'Unable to reach VPN provider.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'ok' => true,
            'environment' => (string) ($data['environment'] ?? $this->settings->getEnvironment()),
            'maintenance' => (bool) ($data['maintenance'] ?? false),
        ];
    }

    /**
     * Fetch the provider wallet balance.
     *
     * @return array{ok: bool, currency?: string, balance?: string, environment?: string, message?: string}
     */
    public function getBalance(): array
    {
        $response = $this->send('GET', '/v1/balance');

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => (string) ($response['error_message'] ?? 'Unable to retrieve provider balance.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'ok' => true,
            'currency' => (string) ($data['currency'] ?? 'NGN'),
            'balance' => (string) ($data['balance'] ?? '0.00'),
            'environment' => (string) ($data['environment'] ?? $this->settings->getEnvironment()),
        ];
    }

    /**
     * Create a VPN order with the upstream provider.
     *
     * @return array{
     *   ok: bool,
     *   provider_order_id?: string,
     *   status?: string,
     *   amount?: string,
     *   currency?: string,
     *   description?: string,
     *   details?: array<string, mixed>,
     *   deliverables?: array<string, mixed>,
     *   raw?: array<string, mixed>,
     *   error_code?: string,
     *   error_message?: string
     * }
     */
    public function createOrder(string $planCode, string $email, string $clientReference): array
    {
        $planValue = is_numeric($planCode) ? (int) $planCode : $planCode;

        $response = $this->send('POST', '/v1/vpn/orders', [
            'plan' => $planValue,
            'email' => $email,
            'client_reference' => $clientReference,
        ]);

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'error_code' => (string) ($response['error_code'] ?? 'provider_error'),
                'error_message' => (string) ($response['error_message'] ?? 'Provider rejected VPN order.'),
                'raw' => is_array($response['raw'] ?? null) ? $response['raw'] : [],
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $details = is_array($data['details'] ?? null) ? $data['details'] : [];

        return [
            'ok' => true,
            'provider_order_id' => (string) ($data['id'] ?? ''),
            'status' => strtolower((string) ($data['status'] ?? 'pending')),
            'amount' => (string) ($data['amount'] ?? '0.00'),
            'currency' => (string) ($data['currency'] ?? 'NGN'),
            'description' => (string) ($data['description'] ?? ''),
            'details' => $details,
            'deliverables' => $this->extractDeliverables($details, $email),
            'raw' => $data,
        ];
    }

    /**
     * Fetch the latest order status from the upstream provider.
     *
     * @return array{
     *   ok: bool,
     *   provider_order_id?: string,
     *   status?: string,
     *   refunded_amount?: string,
     *   details?: array<string, mixed>,
     *   deliverables?: array<string, mixed>,
     *   raw?: array<string, mixed>,
     *   error_code?: string,
     *   error_message?: string
     * }
     */
    public function getOrder(string $providerOrderId): array
    {
        $response = $this->send('GET', '/v1/orders/'.urlencode($providerOrderId));

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'error_code' => (string) ($response['error_code'] ?? 'provider_error'),
                'error_message' => (string) ($response['error_message'] ?? 'Unable to fetch VPN order status.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $details = is_array($data['details'] ?? null) ? $data['details'] : [];
        $deliveryEmail = is_string($details['email'] ?? null) ? $details['email'] : null;

        return [
            'ok' => true,
            'provider_order_id' => (string) ($data['id'] ?? $providerOrderId),
            'status' => strtolower((string) ($data['status'] ?? 'pending')),
            'refunded_amount' => (string) ($data['refunded_amount'] ?? '0.00'),
            'details' => $details,
            'deliverables' => $this->extractDeliverables($details, $deliveryEmail),
            'raw' => $data,
        ];
    }

    /**
     * Verify the incoming webhook signature.
     *
     * Expects headers: X-DDBoost-Timestamp, X-DDBoost-Event-Id, X-DDBoost-Signature (v1=<hmac_sha256>).
     */
    public function verifyWebhookSignature(Request $request, ?string $secret): bool
    {
        if ($secret === null || $secret === '') {
            return false;
        }

        $timestamp = (string) $request->header('X-DDBoost-Timestamp', '');
        $eventId = (string) $request->header('X-DDBoost-Event-Id', '');
        $signature = (string) $request->header('X-DDBoost-Signature', '');

        if ($timestamp === '' || $eventId === '' || $signature === '') {
            return false;
        }

        if (! is_numeric($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $rawBody = $request->getContent();
        $expected = 'v1='.hash_hmac('sha256', "{$timestamp}.{$eventId}.{$rawBody}", $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Parse a webhook payload into a normalized event array.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *   event_id: string,
     *   event_type: string,
     *   provider_order_id: string|null,
     *   client_reference: string|null,
     *   status: string|null,
     *   refunded_amount_kobo: int,
     *   deliverables: array<string, mixed>|null,
     *   raw: array<string, mixed>
     * }
     */
    public function parseWebhookEvent(array $payload): array
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $details = is_array($data['details'] ?? null) ? $data['details'] : [];
        $deliveryEmail = is_string($details['email'] ?? null) ? $details['email'] : null;

        $refundedAmountNaira = (float) ($data['refunded_amount'] ?? 0);

        return [
            'event_id' => (string) ($payload['id'] ?? ''),
            'event_type' => (string) ($payload['type'] ?? ''),
            'provider_order_id' => isset($data['id']) ? (string) $data['id'] : null,
            'client_reference' => isset($data['client_reference']) ? (string) $data['client_reference'] : null,
            'status' => isset($data['status']) ? strtolower((string) $data['status']) : null,
            'refunded_amount_kobo' => (int) round($refundedAmountNaira * 100),
            'deliverables' => $this->extractDeliverables($details, $deliveryEmail),
            'raw' => $payload,
        ];
    }

    /**
     * Extract normalized deliverable metadata from provider details.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    protected function extractDeliverables(array $details, ?string $email = null): array
    {
        $deliverables = [
            'delivery_method' => 'email',
            'email' => $email ?? ($details['email'] ?? null),
        ];

        foreach (['username', 'password', 'activation_code', 'license_key', 'notes'] as $field) {
            if (isset($details[$field]) && is_string($details[$field]) && $details[$field] !== '') {
                $deliverables[$field] = $details[$field];
                $deliverables['delivery_method'] = 'credentials';
            }
        }

        return $deliverables;
    }

    /**
     * Send an HTTP request to the provider with optional HMAC-SHA256 signing.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    protected function send(string $method, string $endpoint, ?array $payload = null): array
    {
        $apiKey = $this->settings->getApiKey();

        if ($apiKey === null || $apiKey === '') {
            return [
                'ok' => false,
                'error_code' => 'provider_not_configured',
                'error_message' => 'VPN provider API key is not configured.',
            ];
        }

        $env = $this->settings->getEnvironment();
        $path = '/'.$env.$endpoint;
        $url = $this->settings->getBaseUrl().$path;
        $methodUpper = strtoupper($method);
        $rawBody = $payload !== null ? (string) json_encode($payload, JSON_UNESCAPED_SLASHES) : '';

        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
            'Accept' => 'application/json',
        ];

        $signingSecret = $this->settings->getSigningSecret();

        if ($signingSecret !== null && $signingSecret !== '') {
            $timestamp = (string) time();
            $nonce = Str::random(16);
            $bodyHash = hash('sha256', $rawBody);
            $toSign = "{$timestamp}.{$nonce}.{$methodUpper}.{$path}.{$bodyHash}";
            $signature = hash_hmac('sha256', $toSign, $signingSecret);

            $headers['X-DDB-Timestamp'] = $timestamp;
            $headers['X-DDB-Nonce'] = $nonce;
            $headers['X-DDB-Signature'] = $signature;
        }

        try {
            $request = Http::timeout($this->settings->getTimeout())
                ->withHeaders($headers);

            /** @var Response $response */
            $response = $methodUpper === 'GET'
                ? $request->get($url)
                : $request->withBody($rawBody, 'application/json')->send($methodUpper, $url);

            $json = $response->json();

            if ($response->successful() && is_array($json) && ($json['success'] ?? false) === true) {
                return [
                    'ok' => true,
                    'data' => $json['data'] ?? [],
                    'raw' => $json,
                ];
            }

            $error = is_array($json['error'] ?? null) ? $json['error'] : [];

            return [
                'ok' => false,
                'error_code' => (string) ($error['code'] ?? 'provider_http_'.$response->status()),
                'error_message' => (string) ($error['message'] ?? 'Provider returned HTTP '.$response->status()),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error_code' => 'provider_unreachable',
                'error_message' => 'Unable to communicate with VPN provider: '.$e->getMessage(),
            ];
        }
    }
}
