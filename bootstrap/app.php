<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'onepass.auth' => \App\Http\Middleware\EnsureOnePassAuthenticated::class,
        ]);
        // Let the OnePass AdminShell canvas embed this app (CSP frame-ancestors),
        // and accept signed OnePass webhooks without a browser CSRF token.
        $middleware->appendToGroup('web', \App\Http\Middleware\AllowAdminShellFraming::class);
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
