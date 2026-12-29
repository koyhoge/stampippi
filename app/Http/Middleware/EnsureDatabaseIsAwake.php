<?php

namespace App\Http\Middleware;

use App\Services\DbWakeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDatabaseIsAwake
{
    public function __construct(private DbWakeService $wake) {}

    /**
     * Gate for the Aurora auto-pause resume window.
     *
     * While the cluster is paused, the first request would otherwise hang
     * until the resume completes. When the awake flag is missing, probe
     * the database with a short timeout; if it does not answer, serve the
     * standalone waiting page right away. Its JavaScript polls the wake
     * endpoint and redirects to the original URL once the DB is ready.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Requests that ServeGuestSnapshot has already determined do
        // not need the database (definite guests on DB-free paths) skip
        // the probe entirely, so guest traffic cannot wake the cluster.
        if ($request->attributes->get(ServeGuestSnapshot::DB_FREE_ATTRIBUTE)) {
            return $next($request);
        }

        // Only intercept plain page navigations. Form posts (check-in),
        // JSON/AJAX calls, the wake endpoint and the health check pass
        // through untouched.
        if (
            ! $request->isMethod('GET')
            || $request->expectsJson()
            || $request->is('__db-wake')
            || $request->is('up')
        ) {
            return $next($request);
        }

        if ($this->wake->flagPresent()) {
            // Pass through, but do NOT extend the flag here. The flag
            // must expire one TTL after the last successful probe.
            // Refreshing it on unverified traffic lets requests that
            // never touch the database keep it alive while the cluster
            // pauses, and the first real query after that hangs on the
            // paused cluster instead of getting the waiting page.
            return $next($request);
        }

        if ($this->wake->probe()) {
            return $next($request);
        }

        return response()
            ->view('db-waking', ['target' => $request->fullUrl()], 503)
            ->header('Retry-After', '5');
    }
}
