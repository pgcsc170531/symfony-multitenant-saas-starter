<?php

declare(strict_types=1);

namespace App\Http;

use App\Tenancy\Registry;

/**
 * 10 §7 A4 — a small, database-backed throttle for the doors that have no
 * session in front of them.
 *
 * The whole application is guarded by a login; three doors are not: the agency
 * signup (anyone can post it), the rider's six-digit code (a million guesses is
 * a script, not a person) and the partner delivery API (a bearer link). Those
 * three get a counter here.
 *
 * One row per bucket per window: the window is a fixed-length slot aligned to
 * the epoch, so the count resets by moving to the next slot — no cron, no
 * cleanup job that has to run for the limit to work (stale slots are pruned
 * now and then when a bucket is hit).
 *
 * It fails **open**: if the registry cannot be read the request is allowed
 * through, because the registry being down already takes the whole platform
 * down — refusing a rider's "delivered" because a counter was unreachable would
 * lose a delivery report for no security gain.
 */
final class RateLimiter
{
    public function __construct(private readonly Registry $registry)
    {
    }

    /**
     * The fixed-length slot a moment falls in, aligned to the epoch.
     *
     * Split out from `hit()` because it is the only part worth testing without
     * a database: the slot must not drift (two calls a second apart are in the
     * same slot) and must never be in the future.
     */
    public static function windowAt(int $now, int $seconds): int
    {
        $seconds = max(1, $seconds);

        return $now - ($now % $seconds);
    }

    /**
     * Count one hit and say whether it is inside the limit.
     *
     * @return array{allowed:bool,remaining:int,retry_after:int} retry_after is in seconds, 0 when allowed
     */
    public function hit(string $bucket, int $max, int $seconds): array
    {
        $now = time();
        $seconds = max(1, $seconds);
        $windowStart = self::windowAt($now, $seconds);
        $slot = date('Y-m-d H:i:s', $windowStart);

        try {
            $db = $this->registry->landlordConnection();

            $db->executeStatement(
                'INSERT INTO rate_hits (bucket, window_started_at, hits) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1',
                [$bucket, $slot]
            );

            $hits = (int) $db->fetchOne(
                'SELECT hits FROM rate_hits WHERE bucket = ? AND window_started_at = ?',
                [$bucket, $slot]
            );

            // Stale slots are not needed once their window has passed; prune a
            // day of them now and then, on whichever hit happens to run.
            if (random_int(1, 100) === 1) {
                $db->executeStatement(
                    'DELETE FROM rate_hits WHERE window_started_at < ?',
                    [date('Y-m-d H:i:s', $now - 86400)]
                );
            }
        } catch (\Throwable) {
            return ['allowed' => true, 'remaining' => $max, 'retry_after' => 0];
        }

        $allowed = $hits <= $max;

        return [
            'allowed' => $allowed,
            'remaining' => max(0, $max - $hits),
            'retry_after' => $allowed ? 0 : max(1, $windowStart + $seconds - $now),
        ];
    }
}
