<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the OnePass AdminShell (and only that origin, besides 'self')
 * to embed this app in its protected canvas iframe, per the AdminShell
 * integration docs. CSP frame-ancestors governs modern browsers, so a
 * blanket X-Frame-Options: DENY/SAMEORIGIN must not be emitted.
 */
class AllowAdminShellFraming
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('services.onepass.adminshell.enabled')) {
            $origin = rtrim((string) config('services.onepass.adminshell.origin', ''), '/');
            if ($origin !== '') {
                $response->headers->set('Content-Security-Policy', "frame-ancestors 'self' {$origin}");
                $response->headers->remove('X-Frame-Options');
            }
        }

        return $response;
    }
}
