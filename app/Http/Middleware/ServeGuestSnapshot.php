<?php

namespace App\Http\Middleware;

use App\Services\GuestSnapshotStore;
use App\Services\LoginSessionDetector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ServeGuestSnapshot
{
    /**
     * Request attribute read by EnsureDatabaseIsAwake: when true, the
     * request must not trigger a database probe/wake-up.
     */
    public const DB_FREE_ATTRIBUTE = 'guest.db_free';

    // Request attribute marking a guest render whose response may be
    // captured as a snapshot on the way back out.
    private const CAPTURE_ATTRIBUTE = 'guest.capture_snapshot';

    public function __construct(
        private LoginSessionDetector $detector,
        private GuestSnapshotStore $snapshots,
    ) {}

    /**
     * Keeps guest traffic from waking the auto-paused Aurora cluster.
     *
     * This runs as the outermost global middleware, before routing and
     * before the session starts:
     *
     * - Junk probe paths (/.env, *.php, ...) get a static 404. They are
     *   not app routes, so without this they would 404 anyway; doing it
     *   here keeps them out of the whole stack.
     * - Logged-in (or undetectable) requests pass through untouched and
     *   keep using the existing wake-up gate.
     * - Definite guests are served a cached HTML snapshot of public
     *   pages when one exists. On a miss the request renders through
     *   the normal flow (gate included) and the response is captured
     *   as the snapshot for the next guest.
     * - Guest requests that have no snapshot and need no data (OAuth
     *   redirects, auth-only pages, unknown paths) are marked DB-free
     *   so the gate does not probe on their behalf. The public JSON
     *   endpoints and a genuine OAuth callback (code + state) are the
     *   exception: they answer from the database, so they keep the
     *   normal gate flow.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isJunkPath($request)) {
            return $this->respond($request, $this->junkResponse());
        }

        if (config('app.dev_tools')) {
            // Dev tools mode (GPS simulator, one-click login) is a
            // development setup where the operator expects the live
            // database, and page rendering depends on that mode.
            // Snapshots are a production optimization, so stay out of
            // the way entirely; otherwise a page rendered with dev
            // tools on would be captured and later served in contexts
            // where they are off.
            return $next($request);
        }

        if (
            ! $request->isMethod('GET')
            || $request->expectsJson()
            || $request->is('__db-wake')
            || $request->is('up')
        ) {
            return $next($request);
        }

        if ($this->detector->classify($request) !== LoginSessionDetector::GUEST) {
            // Logged in, or detection failed: leave the request to the
            // existing wake-up gate exactly as before.
            return $next($request);
        }

        // Definite guest from here on.
        if ($request->is('auth/*/callback')) {
            if ($request->query('code') && $request->query('state')) {
                // A real OAuth callback needs the database to find or
                // create the user; let the gate handle it.
                return $next($request);
            }

            // A callback without code/state cannot log anyone in; the
            // controller just redirects back to the login page.
            return $this->dbFree($request, $next);
        }

        if ($this->isJsonDataPath($request)) {
            // Public JSON endpoints answer live data from the database.
            return $next($request);
        }

        if ($this->isSnapshotPath($request)) {
            $snapshot = $this->snapshots->get($this->snapshots->keyFor($request));
            if ($snapshot !== null) {
                return $this->respond($request, response($snapshot, 200, [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'X-Guest-Snapshot' => 'hit',
                ]));
            }

            if ($this->isStaticPath($request)) {
                // The page renders without any database access, so it
                // does not need the gate even on a snapshot miss.
                $request->attributes->set(self::DB_FREE_ATTRIBUTE, true);
            }

            $request->attributes->set(self::CAPTURE_ATTRIBUTE, true);
            $response = $next($request);
            $this->capture($request, $response);

            return $response;
        }

        return $this->dbFree($request, $next);
    }

    private function dbFree(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::DB_FREE_ATTRIBUTE, true);

        return $next($request);
    }

    private function capture(Request $request, Response $response): void
    {
        if (! $request->attributes->get(self::CAPTURE_ATTRIBUTE)) {
            return;
        }

        if ($response->getStatusCode() !== 200) {
            return;
        }

        if (! str_contains((string) $response->headers->get('Content-Type', ''), 'text/html')) {
            return;
        }

        try {
            if ($request->hasSession()) {
                // A page rendered with one-off flash data (status
                // messages, validation errors, ...) must not become
                // the snapshot shown to every other guest.
                $session = $request->session();
                $flashed = array_merge(
                    (array) $session->get('_flash.new', []),
                    (array) $session->get('_flash.old', [])
                );
                if ($flashed !== []) {
                    return;
                }
            }
        } catch (Throwable) {
            // When in doubt, do not capture.
            return;
        }

        $content = $response->getContent();
        if (is_string($content) && $content !== '') {
            $this->snapshots->put($this->snapshots->keyFor($request), $content);
        }
    }

    /**
     * Short-circuit responses skip the rest of the global stack, so run
     * them through the security headers middleware explicitly to keep
     * the headers identical to normally rendered pages.
     */
    private function respond(Request $request, Response $response): Response
    {
        return app(SecurityHeadersMiddleware::class)->handle($request, fn () => $response);
    }

    private function junkResponse(): Response
    {
        return response(
            '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>404 Not Found</h1></body></html>',
            404,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-Guest-Snapshot' => 'blocked',
            ]
        );
    }

    private function isJunkPath(Request $request): bool
    {
        // Explicit probe patterns only. None of these can be a real
        // route of this app (no route contains ".php", ".env" or ".git"
        // segments), so answering them here cannot shadow a real page.
        return $request->is([
            '.env', '.env.*', '*/.env', '*/.env.*',
            '*.php',
            '.git', '.git/*', '*/.git/*',
            'wp-admin', 'wp-admin/*',
        ]);
    }

    private function isJsonDataPath(Request $request): bool
    {
        return $request->is([
            'rallies/*/participants',
            'rallies/*/locations/*/checkins',
        ]);
    }

    private function isSnapshotPath(Request $request): bool
    {
        return $request->path() === '/'
            || $request->is(['privacy', 'login', 'groups/*', 'series/*', 'rallies/*']);
    }

    private function isStaticPath(Request $request): bool
    {
        // Pages whose controller never queries the database.
        return $request->is('privacy');
    }
}
