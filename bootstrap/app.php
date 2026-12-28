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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));
        // Outermost global middleware: serves guest snapshots and
        // static 404s for probe paths, and marks DB-free guest requests
        // before routing, the session, or the wake-up gate run.
        $middleware->prepend(\App\Http\Middleware\ServeGuestSnapshot::class);
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);
        // Must run before the session starts so the waiting page can be
        // served without touching the database or the session.
        $middleware->prependToGroup('web', \App\Http\Middleware\EnsureDatabaseIsAwake::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

