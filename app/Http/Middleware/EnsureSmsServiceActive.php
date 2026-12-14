<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Models\WebsiteService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSmsServiceActive
{
    /**
     * Ensure the SMS verification service is active in Korak Services.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! WebsiteService::isServiceActive('sms')) {
            $service = WebsiteService::findByCode('sms');

            return ApiResponse::error(
                message: $service?->maintenance_message ?: 'SMS verification service is currently unavailable.',
                code: 'service_unavailable',
                status: 503,
            );
        }

        return $next($request);
    }
}
