<?php

declare(strict_types=1);

namespace App\Health;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;

/**
 * What failed, and how often — the console's own answer to "is the platform
 * healthy, and if not, which shop is it hurting?".
 *
 * ONE ROW PER DISTINCT FAILURE, not per request. A loop that throws a thousand
 * times must not bury the other nine problems, so failures are grouped by a
 * fingerprint (exception class + route + the first line of the message) and the
 * row carries a hit counter and the first/last time it was seen. That is the
 * difference between a log file and something an operator can act on.
 *
 * IT NEVER STORES A STACK TRACE, a parameter value or a session. The message is
 * cut short and stripped of anything that looks like a credential, because this
 * table is read in a browser.
 *
 * It is not the audit trail: audit is who did what on purpose. This is what went
 * wrong without anybody asking.
 */
final class ErrorLog
{
    private const MAX_MESSAGE = 500;

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * Record one failure. Never throws: logging a problem must not become a
     * second problem.
     */
    public function record(\Throwable $error, ?Request $request = null, int $status = 500): void
    {
        try {
            $route = $request !== null
                ? '/' . ltrim($request->getPathInfo(), '/')
                : 'cli';
            $method = $request !== null ? $request->getMethod() : 'CLI';
            $kind = \get_class($error);
            $message = $this->clean($error->getMessage());
            $tenantKey = $request !== null
                ? (string) ($request->attributes->get('_tenant_key') ?? '')
                : '';

            if ($tenantKey === '' && $request !== null) {
                $tenantKey = (string) $request->getHost();
            }

            $fingerprint = sha1($kind . '|' . $route . '|' . substr($message, 0, 120));
            $now = date('Y-m-d H:i:s');

            $this->db()->executeStatement(
                'INSERT INTO app_errors (fingerprint, kind, message, route, method, status, tenant_key, host, hits, first_seen, last_seen)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen),'
                . ' status = VALUES(status), message = VALUES(message), tenant_key = VALUES(tenant_key),'
                . ' host = VALUES(host)',
                [
                    $fingerprint,
                    substr($kind, 0, 120),
                    substr($message, 0, self::MAX_MESSAGE),
                    substr($route, 0, 190),
                    substr($method, 0, 10),
                    $status,
                    substr($tenantKey, 0, 60),
                    substr($request !== null ? strtolower($request->getHost()) : '', 0, 120),
                    $now,
                    $now,
                ]
            );
        } catch (\Throwable) {
            // No registry, no reader, read-only account… nothing to do.
        }
    }

    /**
     * The failures, newest first — for the console screen.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 60): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM app_errors ORDER BY last_seen DESC LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * One row, for the re-check: the probe needs its method, route and host.
     *
     * @return array<string,mixed>|null
     */
    public function get(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM app_errors WHERE id = ? LIMIT 1', [$id]);

            return $row === false ? null : $row;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Remember that the row was re-checked, and what the replay answered.
     * The hit counter is left alone: a check is not a customer hitting the bug.
     */
    public function markChecked(int $id, ?int $status): void
    {
        try {
            $this->db()->executeStatement(
                'UPDATE app_errors SET last_checked_at = ?, last_check_status = ? WHERE id = ?',
                [date('Y-m-d H:i:s'), $status, $id]
            );
        } catch (\Throwable) {
            // A failed bookkeeping must not turn into a second failure.
        }
    }

    /**
     * Drop a row an operator has confirmed is no longer happening. Only ever
     * called from the console's deliberate "clear" action, which is audited.
     */
    public function forget(int $id): void
    {
        try {
            $this->db()->executeStatement('DELETE FROM app_errors WHERE id = ?', [$id]);
        } catch (\Throwable) {
            // Nothing to do: the row is still there, the operator can retry.
        }
    }

    /**
     * How many distinct failures in the last `$hours`, and how many hits in
     * total — the two numbers the dashboard tile shows.
     *
     * @return array{problems:int,hits:int}
     */
    public function summary(int $hours = 24): array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT COUNT(*) AS problems, COALESCE(SUM(hits), 0) AS hits FROM app_errors WHERE last_seen >= ?',
                [date('Y-m-d H:i:s', time() - max(1, $hours) * 3600)]
            );

            return [
                'problems' => (int) ($row['problems'] ?? 0),
                'hits' => (int) ($row['hits'] ?? 0),
            ];
        } catch (\Throwable) {
            return ['problems' => 0, 'hits' => 0];
        }
    }

    /**
     * What to do about one row. Not stored: it follows from the exception, so
     * improving the hint improves every past row too.
     */
    public function hint(string $kind, int $status): string
    {
        if (str_contains($kind, 'HttpException') || str_contains($kind, 'NotFound')) {
            return 'health_hint_not_found';
        }

        if (str_contains($kind, 'Refusal') || $status === 403) {
            return 'health_hint_refused';
        }

        if (str_contains($kind, 'Registry') || str_contains($kind, 'DBAL') || str_contains($kind, 'Database')) {
            return 'health_hint_database';
        }

        if (str_contains($kind, 'Mapping') || str_contains($kind, 'Twig') || str_contains($kind, 'Undefined')) {
            return 'health_hint_template';
        }

        return 'health_hint_generic';
    }

    /** A message safe to read in a browser: one line, no credentials. */
    private function clean(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', strip_tags($message)) ?? '');

        $message = preg_replace('/(password|passwd|secret|token|key)\s*[=:]\s*\S+/i', '$1=***', $message) ?? $message;

        return $message;
    }
}
