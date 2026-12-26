<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\SmsActivation;
use App\Services\Sms\SmsActivationService;
use App\Services\Sms\SmsSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SmsWebhookController extends Controller
{
    public const RECENT_WEBHOOKS_CACHE_KEY = 'sms:recent_webhooks';

    /**
     * Handle incoming SMS OTP webhook payloads from the configured provider.
     */
    public function __invoke(
        Request $request,
        SmsActivationService $smsService,
        SmsSettingsService $settings,
    ): JsonResponse {
        $allowedIps = $settings->getAllowedWebhookIps();
        $webhookSecret = $settings->getWebhookSecret();
        $relayHeaderSecret = (string) $request->header('X-Webhook-Relay-Secret', '');
        $clientIp = (string) $request->ip();
        $requestId = $request->header('X-Request-ID');
        $relayAuthorized = $webhookSecret !== null
            && $relayHeaderSecret !== ''
            && hash_equals($webhookSecret, $relayHeaderSecret);
        $payload = $request->all();
        $rawActivationId = $payload['activationId'] ?? $payload['activation_id'] ?? $payload['id'] ?? null;

        Log::info('[Webhook Trace 2/4] Reached SmsWebhookController::__invoke', [
            'request_id' => $requestId,
            'ip' => $clientIp,
            'ips' => $request->ips(),
            'allowed_ips' => $allowedIps,
            'relay_authorized' => $relayAuthorized,
            'source_ip_header' => $request->header('X-Webhook-Source-Ip'),
            'method' => $request->method(),
            'user_agent' => $request->userAgent(),
            'payload' => $payload,
        ]);

        if (! $relayAuthorized && $allowedIps !== [] && ! in_array($clientIp, $allowedIps, true)) {
            $reason = $webhookSecret !== null && $relayHeaderSecret === ''
                ? "Rejected 403: IP {$clientIp} not whitelisted and X-Webhook-Relay-Secret header missing."
                : ($webhookSecret !== null
                    ? "Rejected 403: X-Webhook-Relay-Secret mismatch from IP {$clientIp}."
                    : "Rejected 403: IP {$clientIp} not in Allowed Webhook IPs whitelist.");

            Log::warning('[Webhook Trace 2b] Rejected SMS webhook from unauthorized IP', [
                'request_id' => $requestId,
                'ip' => $clientIp,
                'allowed_ips' => $allowedIps,
                'reason' => $reason,
            ]);

            $this->recordRecentWebhook(
                request: $request,
                payload: $payload,
                httpStatus: 403,
                relayAuthorized: $relayAuthorized,
                rawActivationId: $rawActivationId,
                activation: null,
                outcome: $reason,
            );

            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized webhook origin.',
            ], 403);
        }

        $activation = $smsService->handleIncomingWebhook($payload);

        $outcome = match (true) {
            $activation !== null => "Matched {$activation->reference} ({$activation->status->value})",
            $rawActivationId === null || $rawActivationId === '' => 'Accepted 200 (Payload missing activationId)',
            default => "Accepted 200 (No local order with provider_activation_id={$rawActivationId})",
        };

        $this->recordRecentWebhook(
            request: $request,
            payload: $payload,
            httpStatus: 200,
            relayAuthorized: $relayAuthorized,
            rawActivationId: $rawActivationId,
            activation: $activation,
            outcome: $outcome,
        );

        Log::info('[Webhook Trace 3/4] Processed SmsWebhookController::__invoke', [
            'request_id' => $requestId,
            'matched_activation_id' => $activation?->id,
            'matched_reference' => $activation?->reference,
            'activation_status' => $activation?->status->value,
            'outcome' => $outcome,
        ]);

        // Return 200 promptly per provider specification so deliveries are acknowledged
        return response()->json([
            'status' => 'ok',
        ]);
    }

    /**
     * Store the latest 15 incoming webhook attempts in cache for Admin troubleshooting (independent of LOG_LEVEL).
     *
     * @param  array<string, mixed>  $payload
     */
    protected function recordRecentWebhook(
        Request $request,
        array $payload,
        int $httpStatus,
        bool $relayAuthorized,
        mixed $rawActivationId,
        ?SmsActivation $activation,
        string $outcome,
    ): void {
        $recent = Cache::get(self::RECENT_WEBHOOKS_CACHE_KEY, []);
        if (! is_array($recent)) {
            $recent = [];
        }

        array_unshift($recent, [
            'time' => now()->format('Y-m-d H:i:s'),
            'http_status' => $httpStatus,
            'ip' => (string) $request->ip(),
            'source_ip' => $request->header('X-Webhook-Source-Ip'),
            'user_agent' => (string) $request->userAgent(),
            'relay_authorized' => $relayAuthorized,
            'activation_id' => $rawActivationId !== null ? (string) $rawActivationId : null,
            'code' => isset($payload['code']) ? (string) $payload['code'] : (isset($payload['smsCode']) ? (string) $payload['smsCode'] : null),
            'matched_reference' => $activation?->reference,
            'outcome' => $outcome,
            'payload_keys' => array_keys($payload),
        ]);

        Cache::put(self::RECENT_WEBHOOKS_CACHE_KEY, array_slice($recent, 0, 15), now()->addDays(2));
    }

    /**
     * Health-check ping endpoint for webhook URL verification.
     */
    public function ping(Request $request): JsonResponse
    {
        Log::info('[Webhook Trace 2/4] Reached SmsWebhookController::ping', [
            'request_id' => $request->header('X-Request-ID'),
            'ip' => $request->ip(),
            'method' => $request->method(),
        ]);

        return response()->json([
            'status' => 'ok',
            'message' => 'SMS webhook listener is active.',
        ]);
    }
}
