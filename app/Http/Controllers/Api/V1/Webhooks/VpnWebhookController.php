<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Exceptions\VpnOrderException;
use App\Http\Controllers\Controller;
use App\Services\Vpn\VpnOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VpnWebhookController extends Controller
{
    /**
     * Handle incoming VPN provider webhook payloads.
     */
    public function __invoke(
        Request $request,
        VpnOrderService $vpnOrderService,
        ?string $provider = null,
    ): JsonResponse {
        Log::info('Incoming VPN webhook request', [
            'ip' => $request->ip(),
            'provider' => $provider ?? 'active',
            'event_type' => $request->input('type'),
        ]);

        try {
            $result = $vpnOrderService->handleWebhook($provider, $request);
        } catch (VpnOrderException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'status' => 'ok',
            'message' => $result['message'],
        ], 200);
    }

    /**
     * Health-check ping endpoint for webhook URL verification.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'VPN webhook listener is active.',
        ], 200);
    }
}
