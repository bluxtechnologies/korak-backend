<?php

namespace App\Http\Middleware;

use App\Models\WebsiteService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailServiceActive
{
    /**
     * Ensure the disposable emails service is active in Korak Services.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! WebsiteService::isServiceActive('disposable_emails')) {
            return WebsiteService::unavailableApiResponse(
                service: WebsiteService::findByCode('disposable_emails'),
                fallbackCode: 'disposable_emails',
                fallbackMessage: 'Disposable email service is currently unavailable.',
            );
        }

        return $next($request);
    }
}
