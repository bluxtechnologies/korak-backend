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
        $clientIp = (string) $request->ip();

        Log::info('Incoming SMS webhook request', [
            'ip' => $clientIp,
            'method' => $request->method(),
            'user_agent' => $request->userAgent(),
            'payload_keys' => array_keys($request->all()),
        ]);

        if ($allowedIps !== [] && ! in_array($clientIp, $allowedIps, true)) {
            Log::warning('Rejected SMS webhook from unauthorized IP', ['ip' => $clientIp]);

            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized webhook origin.',
            ], 403);
        }

        $payload = $request->all();

        $smsService->handleIncomingWebhook($payload);

        // Return 200 promptly per provider specification so deliveries are acknowledged
        return response()->json([
            'status' => 'ok',
        ]);
    }

    /**
     * Health-check ping endpoint for webhook URL verification.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'SMS webhook listener is active.',
        ]);
    }
}
