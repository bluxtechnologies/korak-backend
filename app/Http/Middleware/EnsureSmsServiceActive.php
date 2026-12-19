<?php

namespace App\Http\Middleware;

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
            return WebsiteService::unavailableApiResponse(
                service: WebsiteService::findByCode('sms'),
                fallbackCode: 'sms',
                fallbackMessage: 'SMS verification service is currently unavailable.',
            );
        }

        return $next($request);
    }
}
