<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureRequestId
{
    /**
     * Header key used for request correlation.
     */
    public const HEADER_NAME = 'X-Request-ID';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $incomingId = $request->header(self::HEADER_NAME);

        $requestId = $this->isValidRequestId($incomingId)
            ? (string) $incomingId
            : (string) Str::ulid();

        $request->headers->set(self::HEADER_NAME, $requestId);
        $request->attributes->set('request_id', $requestId);

        Context::add('request_id', $requestId);

        $isWebhook = $request->is('api/v1/webhooks/*') || $request->is('webhooks/*');

        if ($isWebhook) {
            Log::info('[Webhook Trace 1/4] Request entered EnsureRequestId (pre-routing)', [
                'request_id' => $requestId,
                'app_env' => config('app.env'),
                'app_debug' => (bool) config('app.debug'),
                'method' => $request->method(),
                'full_url' => $request->fullUrl(),
                'path' => $request->path(),
                'ip' => $request->ip(),
                'ips' => $request->ips(),
                'user_agent' => $request->userAgent(),
                'content_type' => $request->header('Content-Type'),
                'x_forwarded_for' => $request->header('X-Forwarded-For'),
                'cf_connecting_ip' => $request->header('CF-Connecting-IP'),
                'raw_body' => Str::limit((string) $request->getContent(), 1000),
            ]);
        }

        $response = $next($request);

        if ($isWebhook) {
            Log::info('[Webhook Trace 4/4] Response leaving EnsureRequestId', [
                'request_id' => $requestId,
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'allow_header' => $response->headers->get('Allow'),
            ]);
        }

        $response->headers->set(self::HEADER_NAME, $requestId);

        return $response;
    }

    /**
     * Determine if the given request ID conforms to safe correlation ID standards.
     */
    protected function isValidRequestId(mixed $id): bool
    {
        if (! is_string($id)) {
            return false;
        }

        return (bool) preg_match('/^[a-zA-Z0-9_\-\.]{1,100}$/', $id);
    }
}
