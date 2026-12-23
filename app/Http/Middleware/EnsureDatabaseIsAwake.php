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
            $this->wake->markAwake();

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
