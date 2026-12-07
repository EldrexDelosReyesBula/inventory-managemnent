<?php

namespace App\Http\Middleware;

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

        return $next($request);
    }
}
