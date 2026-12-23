<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Sms\SmsActivationService;
use App\Services\Sms\SmsSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SmsWebhookController extends Controller
{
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

        Log::info('[Webhook Trace 2/4] Reached SmsWebhookController::__invoke', [
            'request_id' => $requestId,
            'ip' => $clientIp,
            'ips' => $request->ips(),
            'allowed_ips' => $allowedIps,
            'relay_authorized' => $relayAuthorized,
            'source_ip_header' => $request->header('X-Webhook-Source-Ip'),
            'method' => $request->method(),
            'user_agent' => $request->userAgent(),
            'payload' => $request->all(),
        ]);

        if (! $relayAuthorized && $allowedIps !== [] && ! in_array($clientIp, $allowedIps, true)) {
            Log::warning('[Webhook Trace 2b] Rejected SMS webhook from unauthorized IP', [
                'request_id' => $requestId,
                'ip' => $clientIp,
                'allowed_ips' => $allowedIps,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized webhook origin.',
            ], 403);
        }

        $payload = $request->all();

        $activation = $smsService->handleIncomingWebhook($payload);

        Log::info('[Webhook Trace 3/4] Processed SmsWebhookController::__invoke', [
            'request_id' => $requestId,
            'matched_activation_id' => $activation?->id,
            'matched_reference' => $activation?->reference,
            'activation_status' => $activation?->status->value,
        ]);

        // Return 200 promptly per provider specification so deliveries are acknowledged
        return response()->json([
            'status' => 'ok',
        ]);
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
