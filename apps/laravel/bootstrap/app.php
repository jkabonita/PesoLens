<?php

use App\Http\Middleware\RequirePrivateApiToken;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->api(prepend: ['throttle:120,1', RequirePrivateApiToken::class]);
        if (env('TRUST_PROXIES', false)) {
            // Render can forward through multiple internal hops. Resolve the same
            // nearest public address for both request throttling and IP location.
            $middleware->trustProxies(at: ['REMOTE_ADDR', 'PRIVATE_SUBNETS']);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
