<?php

namespace App\Services\Email\Drivers;

use App\Contracts\EmailProviderContract;
use App\Services\Email\EmailSettingsService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AggregatorV1EmailDriver implements EmailProviderContract
{
    /**
     * Create a new AggregatorV1EmailDriver instance (DDBoost Email Activations).
     */
    public function __construct(
        protected EmailSettingsService $settings,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function driverKey(): string
    {
        return 'aggregator_v1';
    }

    /**
     * {@inheritdoc}
     */
    public function getDomains(string $site): array
    {
        $response = $this->send('GET', '/v1/emails/catalog', ['site' => $site]);

        if (! ($response['ok'] ?? false)) {
            return [
                'status' => 'error',
                'code' => (string) ($response['error_code'] ?? 'provider_error'),
                'message' => (string) ($response['error_message'] ?? 'Failed to retrieve available email domains.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $rows = is_array($items['domains'] ?? null) ? $items['domains'] : [];

        $domains = [];
        foreach ($rows as $row) {
            if (! is_array($row) || empty($row['domain'])) {
                continue;
            }

            $domains[] = [
                'name' => (string) $row['domain'],
                'cost' => (float) ($row['price'] ?? 0),
                'currency' => 'NGN',
                'count' => (int) ($row['in_stock'] ?? 0),
            ];
        }

        return [
            'status' => 'success',
            'data' => $domains,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function purchaseEmail(
        string $site,
        string $domain,
        ?float $maxPriceUsd = null,
    ): array {
        $clientReference = 'korak-eml-'.strtolower((string) Str::ulid());

        $response = $this->send('POST', '/v1/emails/orders', null, [
            'site' => $site,
            'domain' => $domain,
            'client_reference' => $clientReference,
        ]);

        if (! ($response['ok'] ?? false)) {
            return [
                'status' => 'error',
                'code' => (string) ($response['error_code'] ?? 'provider_error'),
                'message' => (string) ($response['error_message'] ?? 'Unable to purchase disposable email.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'status' => 'success',
            'activation' => $this->normalizeOrder($data, $site),
        ];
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
        $activations = [];

        for ($i = 0; $i < $count; $i++) {
            $result = $this->purchaseEmail($site, $domain, $maxPriceUsd);

            if (($result['status'] ?? 'error') !== 'success' || empty($result['activation'])) {
                if ($activations === []) {
                    return $result;
                }

                break;
            }

            $activations[] = $result['activation'];
        }

        return [
            'status' => 'success',
            'activations' => $activations,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getEmailStatus(string $providerEmailId): array
    {
        $response = $this->send('GET', '/v1/orders/'.urlencode($providerEmailId));

        if (! ($response['ok'] ?? false)) {
            return [
                'status' => 'error',
                'code' => (string) ($response['error_code'] ?? 'provider_error'),
                'message' => (string) ($response['error_message'] ?? 'Unable to retrieve email activation status.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'status' => 'success',
            'activation' => $this->normalizeOrder($data),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function reorderEmail(string $providerEmailId): array
    {
        $clientReference = 'korak-eml-re-'.strtolower((string) Str::ulid());

        $response = $this->send('POST', '/v1/emails/orders/'.urlencode($providerEmailId).'/reorder', null, [
            'client_reference' => $clientReference,
        ]);

        if (! ($response['ok'] ?? false)) {
            return [
                'status' => 'error',
                'code' => (string) ($response['error_code'] ?? 'provider_error'),
                'message' => (string) ($response['error_message'] ?? 'Unable to reorder email activation.'),
            ];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'status' => 'success',
            'activation' => $this->normalizeOrder($data),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function cancelEmail(string $providerEmailId): array
    {
        $response = $this->send('POST', '/v1/emails/orders/'.urlencode($providerEmailId).'/cancel');

        if (! ($response['ok'] ?? false)) {
            return [
                'status' => 'error',
                'code' => (string) ($response['error_code'] ?? 'provider_error'),
                'message' => (string) ($response['error_message'] ?? 'Unable to cancel email activation.'),
            ];
        }

        return [
            'status' => 'success',
            'message' => 'Email activation cancelled on provider.',
        ];
    }

    /**
     * Normalize a DDBoost email order into the internal EmailProviderContract shape.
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
    protected function normalizeOrder(array $data, string $fallbackSite = ''): array
    {
        $details = is_array($data['details'] ?? null) ? $data['details'] : [];
        $messages = is_array($details['messages'] ?? null) ? $details['messages'] : [];
        $firstMsg = is_array($messages[0] ?? null) ? $messages[0] : [];

        $code = isset($firstMsg['code']) && $firstMsg['code'] !== '' ? (string) $firstMsg['code'] : null;
        $text = isset($firstMsg['text']) && $firstMsg['text'] !== '' ? (string) $firstMsg['text'] : null;

        $rawStatus = strtoupper((string) ($data['status'] ?? 'PENDING'));
        $activationStatus = strtoupper((string) ($details['activation_status'] ?? ''));

        $mappedStatus = 'WAIT';
        if ($rawStatus === 'OK' || $activationStatus === 'SUCCESS' || $code !== null || $text !== null) {
            $mappedStatus = 'SUCCESS';
        } elseif (in_array($rawStatus, ['CANCEL', 'CANCELED', 'CANCELLED', 'TIMEOUT', 'FAILED'], true) || $activationStatus === 'CANCEL') {
            $mappedStatus = 'CANCEL';
        }

        return [
            'provider_email_id' => (string) ($data['id'] ?? ''),
            'site' => (string) ($details['site'] ?? $fallbackSite),
            'email' => (string) ($details['email'] ?? ''),
            'provider_status' => $mappedStatus,
            'value' => $code,
            'message_text' => $text,
            'cost_usd' => (float) ($data['amount'] ?? 0),
            'currency' => (string) ($data['currency'] ?? 'NGN'),
            'created_at' => isset($data['created_at']) ? (string) $data['created_at'] : null,
        ];
    }

    /**
     * Send an HTTP request to the aggregator gateway with HMAC-SHA256 signing.
     *
     * @param  array<string, mixed>|null  $query
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    protected function send(string $method, string $endpoint, ?array $query = null, ?array $payload = null): array
    {
        $apiKey = $this->settings->getApiKey();

        if ($apiKey === null || $apiKey === '') {
            return [
                'ok' => false,
                'error_code' => 'provider_not_configured',
                'error_message' => 'Email activation provider API key is not configured.',
            ];
        }

        $env = $this->settings->getEnvironment();
        $path = '/'.$env.$endpoint;
        $queryString = $query !== null && $query !== [] ? '?'.http_build_query($query) : '';
        $pathAndQuery = $path.$queryString;
        $url = $this->settings->getBaseUrl().$pathAndQuery;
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
            $toSign = "{$timestamp}.{$nonce}.{$methodUpper}.{$pathAndQuery}.{$bodyHash}";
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
            Log::error('AggregatorV1EmailDriver request exception', ['message' => $e->getMessage(), 'endpoint' => $endpoint]);

            return [
                'ok' => false,
                'error_code' => 'provider_unreachable',
                'error_message' => 'Unable to communicate with email activation provider.',
            ];
        }
    }
}
