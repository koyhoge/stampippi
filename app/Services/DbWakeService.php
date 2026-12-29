<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use PDO;
use Throwable;

class DbWakeService
{
    // Cache key/TTL for the "database is awake" flag. The TTL is kept
    // shorter than the Aurora auto-pause idle period (about 5 minutes).
    // Only a successful probe sets the flag, so it always expires
    // within one TTL of the last verified wake-up.
    private const FLAG_KEY = 'db:awake';

    private const FLAG_TTL_SECONDS = 240;

    // A paused cluster holds connections until the resume finishes, so
    // probes use their own throwaway connection with a short timeout to
    // fail fast instead of blocking the request.
    private const PROBE_TIMEOUT_SECONDS = 2;

    public function flagPresent(): bool
    {
        try {
            return Cache::has(self::FLAG_KEY);
        } catch (Throwable) {
            // Fail open: a broken cache must not lock the site behind the
            // waiting page. Treat errors as "flag missing" and let the
            // probe decide.
            return false;
        }
    }

    public function markAwake(): void
    {
        try {
            Cache::put(self::FLAG_KEY, true, self::FLAG_TTL_SECONDS);
        } catch (Throwable) {
            // The flag is only an optimization; ignore cache errors.
        }
    }

    /**
     * Tries a lightweight query against the default connection.
     * Returns true when the database answers within the probe timeout.
     * A probe attempt also triggers a paused cluster to start resuming.
     */
    public function probe(): bool
    {
        $default = (string) config('database.default');
        $config = (array) config("database.connections.{$default}", []);

        if (($config['driver'] ?? null) !== 'pgsql') {
            // Only PostgreSQL (Aurora Serverless) pauses/resumes.
            return true;
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;connect_timeout=%d',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? 5432,
            $config['database'] ?? '',
            self::PROBE_TIMEOUT_SECONDS
        );
        if (! empty($config['sslmode'])) {
            $dsn .= ';sslmode='.$config['sslmode'];
        }

        try {
            $pdo = new PDO($dsn, $config['username'] ?? null, $config['password'] ?? null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => self::PROBE_TIMEOUT_SECONDS,
            ]);
            $pdo->query('select 1');
        } catch (Throwable) {
            return false;
        }

        $this->markAwake();

        return true;
    }
}
