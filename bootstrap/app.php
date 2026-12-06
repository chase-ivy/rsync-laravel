<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class,   // one counter per route, same limits
        ]);
        
        // Render (and most hosts) put a proxy in front of the app that handles HTTPS.
        // Trusting it makes links, redirects and secure cookies use https://.
        $middleware->trustProxies(at: '*');

        // Private pages are never cached by the browser (Back button after logout, shared computers).
        $middleware->appendToGroup('web', \App\Http\Middleware\NoStoreForAuthenticated::class);
        // A suspended account is logged out on its next request.
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountActive::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
