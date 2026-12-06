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
            'audit.admin' => \App\Http\Middleware\AuditAdminWrites::class,   // Phase A: one activity-log line per admin form
        ]);
        // A suspended account is logged out on its next request (admin Accounts page).
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountActive::class);
        // Phase A: security headers (CSP, no framing, referrer, nosniff, permissions) on every page and response.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Render (and most hosts) put a proxy in front of the app that handles HTTPS.
        // Trusting it makes links, redirects and secure cookies use https://.
        // Only the standard X-Forwarded-For, -Host, -Port and -Proto headers are read (no Prefix or AWS ELB headers; review M7).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
