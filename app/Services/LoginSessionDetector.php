<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class LoginSessionDetector
{
    public const LOGGED_IN = 'logged_in';

    public const GUEST = 'guest';

    public const UNKNOWN = 'unknown';

    /**
     * Classifies a request as logged-in, guest, or unknown without
     * touching the database and without starting the session.
     *
     * The session cookie carries the (encrypted) session id. The raw
     * session payload is read straight from the session handler — the
     * same store StartSession would use — which keeps this driver
     * agnostic (redis in production, file/array elsewhere). Laravel's
     * auth guard stores the user id under a "login_web_<hash>" key, and
     * that key name appears verbatim in the serialized payload, so a
     * substring check is enough; it also avoids unserializing
     * server-side data. A false positive (the string appearing in user
     * data) only falls back to the normal database flow, never to a
     * wrongly shared page.
     *
     * Failures fail open as UNKNOWN so the caller can fall back to the
     * normal flow: a detection problem must never serve a guest page to
     * a logged-in user or lock anyone out.
     */
    public function classify(Request $request): string
    {
        $cookie = $request->cookies->get((string) config('session.cookie'));

        if (! is_string($cookie) || $cookie === '') {
            // No session cookie: this visitor cannot be logged in.
            return self::GUEST;
        }

        try {
            // The session cookie is encrypted by the EncryptCookies
            // middleware, which has not run yet at this point in the
            // stack, so decrypt it the same way that middleware does.
            $sessionId = app('encrypter')->decrypt($cookie, false);
        } catch (Throwable) {
            return self::UNKNOWN;
        }

        if (! is_string($sessionId) || $sessionId === '') {
            return self::UNKNOWN;
        }

        if (preg_match('/^s:\d+:"(.*)";$/s', $sessionId, $matches)) {
            // Some clients encrypt cookie values with serialization
            // enabled; the decrypted value is then a serialized string
            // wrapping the real session id. A genuine session id is a
            // random token and never has this shape, so unwrapping is
            // safe.
            $sessionId = $matches[1];
        }

        if (str_contains($sessionId, '|')) {
            // The decrypted cookie value is "<hash>|<session id>":
            // the framework prefixes the session id with a hash
            // segment, while the session store is keyed by the id
            // alone (the trailing segment).
            $sessionId = Str::afterLast($sessionId, '|');
        }

        try {
            $payload = app('session')->driver()->getHandler()->read($sessionId);
        } catch (Throwable) {
            return self::UNKNOWN;
        }

        if (! is_string($payload) || $payload === '') {
            // No server-side session for this cookie (expired or
            // forged): the visitor is effectively a guest, because the
            // auth guard would not find a login either.
            return self::GUEST;
        }

        return str_contains($payload, 'login_web_') ? self::LOGGED_IN : self::GUEST;
    }
}
