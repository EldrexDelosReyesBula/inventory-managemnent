<?php

namespace App\Http\Middleware;

use App\Services\OnePassAccessGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnePassAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('onepass_user')) {
            return redirect()->guest(route('login'));
        }

        // Signed OnePass webhooks (app.revoked / user.deleted / suspended)
        // revoke access server-side; fail open if the cache is unavailable
        // so a cache outage cannot lock every user out.
        try {
            $revoked = app(OnePassAccessGuard::class)->isRevoked($request->session()->get('onepass_user', []));
        } catch (\Throwable) {
            $revoked = false;
        }

        if ($revoked) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Your OnePass access to Stockroom was revoked. Sign in again if you re-connected the app.');
        }

        return $next($request);
    }
}
