<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class GuestSnapshotStore
{
    // Snapshots live in the cache store (Valkey in production) so serving
    // them never touches the database. They have no TTL: freshness is
    // driven by explicit invalidation whenever the underlying content
    // changes (see AppServiceProvider model hooks).
    private const KEY_PREFIX = 'guest-snapshot:';

    private const INDEX_KEY = 'guest-snapshot:index';

    public function keyFor(Request $request): string
    {
        // Keyed by path only. The public pages do not vary their guest
        // rendering by query string, and ignoring it keeps hit rates up
        // when crawlers attach tracking parameters.
        //
        // The dev tools flag is part of the key because it changes how
        // pages render (GPS simulator, one-click login): a snapshot is
        // only valid for the same rendering context that produced it.
        $context = config('app.dev_tools') ? 'devtools' : 'plain';

        return self::KEY_PREFIX.sha1($request->path().'|'.$context);
    }

    public function get(string $key): ?string
    {
        try {
            $value = Cache::get($key);
        } catch (Throwable) {
            // A broken cache must never break page serving; treat any
            // error as a miss and let the normal flow render the page.
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function put(string $key, string $html): void
    {
        try {
            Cache::forever($key, $this->sanitize($html));

            $index = Cache::get(self::INDEX_KEY, []);
            if (is_array($index) && ! in_array($key, $index, true)) {
                $index[] = $key;
                Cache::forever(self::INDEX_KEY, $index);
            }
        } catch (Throwable) {
            // Snapshots are an optimization; ignore cache errors.
        }
    }

    public function forgetAll(): void
    {
        try {
            $index = Cache::get(self::INDEX_KEY, []);
            if (is_array($index)) {
                foreach ($index as $key) {
                    Cache::forget($key);
                }
            }
            Cache::forget(self::INDEX_KEY);
        } catch (Throwable) {
            // Invalidation must never break the admin save that triggered
            // it; a stale snapshot is acceptable, a failed save is not.
        }
    }

    /**
     * Strips per-session data out of a rendered guest page before it is
     * shared with every other guest. The layout embeds the capturing
     * session's CSRF token (meta tag and hidden form fields); that token
     * is useless to other sessions (their requests would fail CSRF
     * validation either way), so blank it out instead of serving one
     * visitor's token to everyone.
     */
    private function sanitize(string $html): string
    {
        $html = preg_replace('/(<meta\s+name="csrf-token"\s+content=")[^"]*(")/i', '$1$2', $html) ?? $html;
        $html = preg_replace('/(<input[^>]*\sname="_token"[^>]*\svalue=")[^"]*(")/i', '$1$2', $html) ?? $html;
        $html = preg_replace('/(<input[^>]*\svalue=")[^"]*("[^>]*\sname="_token")/i', '$1$2', $html) ?? $html;

        return $html;
    }
}
