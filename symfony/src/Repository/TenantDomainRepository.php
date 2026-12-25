<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * 08 — a business's hostnames (`tenant_domains`), from the business's side.
 *
 * The console could already attach a host by hand; this is the store behind
 * **Settings → Domains**, where the owner types their own domain, reads what to
 * put in their DNS, checks it and picks which hostname is the main one.
 *
 * One host belongs to exactly one business, forever (`host` is UNIQUE) — this
 * class is the only place that rule is applied for the self-serve flow.
 */
final class TenantDomainRepository
{
    public const STATUSES = ['pending', 'verified', 'active', 'failed'];

    /** A hostname: at least two labels, no underscores, ≤253 characters. */
    private const HOST_PATTERN = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    public function __construct(
        private readonly Registry $registry,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_LANDLORD_HOSTS)%')] private readonly string $landlordHosts,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * What an owner typed, as a hostname: a pasted URL is accepted (scheme,
     * path, query, trailing dot all stripped) rather than refused.
     */
    public static function normalise(string $input): string
    {
        $host = strtolower(trim($input));

        if (str_contains($host, '://')) {
            $host = (string) parse_url($host, \PHP_URL_HOST);
        } elseif (str_contains($host, '/')) {
            $host = explode('/', $host, 2)[0];
        }

        if (str_contains($host, '@')) {
            $host = explode('@', $host)[1] ?? '';
        }

        // Strip a port and an IPv6 bracket form; a hostname has neither.
        $host = explode(':', $host)[0];

        return rtrim(trim($host), '.');
    }

    public static function isValid(string $host): bool
    {
        return $host !== '' && \strlen($host) <= 253 && preg_match(self::HOST_PATTERN, $host) === 1;
    }

    /** The platform's own hosts: never claimable as a customer's domain. */
    public function isPlatformHost(string $host): bool
    {
        $base = strtolower(trim($this->baseDomain, '.'));

        if ($base !== '' && ($host === $base || str_ends_with($host, '.' . $base))) {
            return true;
        }

        foreach (explode(',', $this->landlordHosts) as $consoleHost) {
            $consoleHost = strtolower(trim($consoleHost));

            if ($consoleHost !== '' && $host === $consoleHost) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string,mixed>> */
    public function forTenant(int $tenantId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, status = \'active\' DESC, id ASC',
                [$tenantId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** The registry id behind a tenant key (the request's tenant context carries the key). */
    public function tenantIdByKey(string $key): int
    {
        return (int) $this->db()->fetchOne('SELECT id FROM tenants WHERE tenant_key = ? LIMIT 1', [$key]);
    }

    /** @return array<string,mixed>|null */
    public function byId(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM tenant_domains WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * Is this tenant a delivery agency? An agency lives on `<key>.<base>` and
     * nowhere else: it never gets a domain of its own (owner decision
     * 2026-12-25, 10 §1).
     */
    public function isAgency(int $tenantId): bool
    {
        try {
            return (string) $this->db()->fetchOne('SELECT kind FROM tenants WHERE id = ? LIMIT 1', [$tenantId]) === 'agency';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Add (or find) a hostname for this business, `pending` until it answers.
     *
     * @return array{ok:bool,reason:string,domain:?array} reason: added|exists|invalid|platform|taken|agency
     */
    public function add(int $tenantId, string $host): array
    {
        $host = self::normalise($host);

        if (!self::isValid($host)) {
            return ['ok' => false, 'reason' => 'invalid', 'domain' => null];
        }

        if ($this->isAgency($tenantId)) {
            return ['ok' => false, 'reason' => 'agency', 'domain' => null];
        }

        if ($this->isPlatformHost($host)) {
            return ['ok' => false, 'reason' => 'platform', 'domain' => null];
        }

        $existing = $this->db()->fetchAssociative('SELECT * FROM tenant_domains WHERE host = ? LIMIT 1', [$host]);

        if ($existing !== false) {
            if ((int) $existing['tenant_id'] === $tenantId) {
                return ['ok' => true, 'reason' => 'exists', 'domain' => $existing];
            }

            return ['ok' => false, 'reason' => 'taken', 'domain' => null];
        }

        $this->db()->insert('tenant_domains', [
            'tenant_id' => $tenantId,
            'host' => $host,
            'is_primary' => 0,
            'status' => 'pending',
            'verify_token' => bin2hex(random_bytes(16)),
            'verify_method' => $this->methodFor($host),
            'ssl_status' => 'none',
            'fail_count' => 0,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'reason' => 'added', 'domain' => $this->byId((int) $this->db()->lastInsertId())];
    }

    /** The apex has no CNAME to give, so it is verified by its A record. */
    public function methodFor(string $host): string
    {
        return \count(explode('.', $host)) <= 2 ? 'a' : 'cname';
    }

    /** The main address: the host links, emails and print footers use. */
    public function makePrimary(int $tenantId, int $id): bool
    {
        $row = $this->byId($id);

        if ($row === null || (int) $row['tenant_id'] !== $tenantId) {
            return false;
        }

        $this->db()->beginTransaction();

        try {
            $this->db()->executeStatement('UPDATE tenant_domains SET is_primary = 0 WHERE tenant_id = ?', [$tenantId]);
            $this->db()->executeStatement('UPDATE tenant_domains SET is_primary = 1 WHERE id = ?', [$id]);
            $this->db()->commit();
        } catch (\Throwable) {
            try {
                $this->db()->rollBack();
            } catch (\Throwable) {
                // nothing to undo twice
            }

            return false;
        }

        return true;
    }

    /**
     * What the owner has to type at their domain provider, for the screen:
     * record type, the name (only the label they must create) and the value.
     *
     * @param array<string,mixed> $domain
     * @param list<string>        $platformIps addresses the platform host resolves to
     *
     * @return array{type:string,name:string,value:string,raw:string}
     */
    public function instructions(array $domain, string $tenantKey, array $platformIps = []): array
    {
        $host = (string) $domain['host'];
        $labels = explode('.', $host);
        $platformHost = $tenantKey . '.' . strtolower(trim($this->baseDomain, '.'));
        $method = (string) ($domain['verify_method'] ?? $this->methodFor($host));

        if ($method === 'a' || \count($labels) <= 2) {
            $value = $platformIps[0] ?? 'the server\'s IP address';

            return [
                'type' => 'A',
                'name' => '@',
                'value' => $value,
                'raw' => $host . '  A  ' . $value,
            ];
        }

        return [
            'type' => 'CNAME',
            'name' => $labels[0],
            'value' => $platformHost,
            'raw' => $labels[0] . '  CNAME  ' . $platformHost,
        ];
    }

    /**
     * Record one verification attempt.
     *
     * @return string the status after the attempt
     */
    public function markCheck(int $id, bool $ok, ?string $error): string
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->byId($id);

        if ($row === null) {
            return '';
        }

        $status = (string) $row['status'];
        $fails = (int) ($row['fail_count'] ?? 0);

        if ($ok) {
            // A pending host becomes active as soon as it answers. D2 inserts a
            // certificate step between the two; until then an answer is enough.
            $status = 'active';
            $fails = 0;
        } else {
            $fails++;

            if ($status === 'pending' && $fails >= 3) {
                // Still pending: the owner may not have finished their DNS.
                $status = 'pending';
            } elseif (\in_array($status, ['active', 'verified'], true) && $fails >= 3) {
                $status = 'failed';
            }
        }

        $this->db()->update('tenant_domains', [
            'status' => $status,
            'fail_count' => $fails,
            'last_checked_at' => $now,
            'last_error' => $ok ? null : mb_substr((string) $error, 0, 255),
            'verified_at' => $ok ? $now : $row['verified_at'],
            'ssl_status' => $ok && (string) $row['ssl_status'] === 'none' ? 'pending' : $row['ssl_status'],
        ], ['id' => $id]);

        return $status;
    }

    /**
     * The hosts the verifier should look at now: a pending one on every run
     * (it is a customer waiting at the screen), the others once a day.
     *
     * @return list<array<string,mixed>>
     */
    public function dueForCheck(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT d.*, t.tenant_key
                   FROM tenant_domains d
                   JOIN tenants t ON t.id = d.tenant_id
                  WHERE (d.status = \'pending\' AND (d.last_checked_at IS NULL OR d.last_checked_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)))
                     OR (d.status IN (\'active\',\'verified\',\'failed\') AND (d.last_checked_at IS NULL OR d.last_checked_at < DATE_SUB(NOW(), INTERVAL 1 DAY)))
               ORDER BY d.id ASC'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** The platform's own addresses, for the A-record instructions. */
    public function platformAddresses(): array
    {
        $base = strtolower(trim($this->baseDomain, '.'));
        $ips = $base !== '' ? @gethostbynamel($base) : false;

        return \is_array($ips) ? array_values($ips) : [];
    }

    /**
     * 08 §7 (D3) — every domain of a business's own that is attached to
     * somebody, with the business it belongs to.
     *
     * The platform subdomains are left out: they are not something the operator
     * attaches, and listing them would bury the rows that matter.
     *
     * @return list<array<string,mixed>>
     */
    public function attachedCustomDomains(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT d.id, d.tenant_id, d.host, d.is_primary, d.status, d.ssl_status,
                        d.last_error, d.last_checked_at, d.created_datetime,
                        t.tenant_key, t.name AS tenant_name, t.kind
                   FROM tenant_domains d
                   JOIN tenants t ON t.id = d.tenant_id
                  WHERE d.host <> CONCAT(t.tenant_key, \'.\', ?)
               ORDER BY t.tenant_key ASC, d.host ASC',
                [strtolower(trim($this->baseDomain, '.'))]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* ------------------------------------------------------------ D2: the TLS */

    /**
     * May a certificate be issued for this host?
     *
     * This is the whole of the app's side of on-demand TLS (08 §6): Caddy asks
     * before it asks Let's Encrypt, and the answer is yes only for a hostname
     * that is somebody's domain and has already proved it points at us. Platform
     * subdomains are the wildcard's business, and an agency never has a domain.
     */
    public function isAllowedForCertificate(string $host): bool
    {
        $host = self::normalise($host);

        if (self::isValid($host) === false || $this->isPlatformHost($host)) {
            return false;
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT d.status, t.kind
                   FROM tenant_domains d
                   JOIN tenants t ON t.id = d.tenant_id
                  WHERE d.host = ?
                  LIMIT 1',
                [$host]
            );
        } catch (\Throwable) {
            return false;
        }

        return \is_array($row)
            && \in_array((string) $row['status'], ['verified', 'active'], true)
            && (string) ($row['kind'] ?? 'business') !== 'agency';
    }

    /**
     * Record what the TLS probe saw.
     *
     * A "no" does not become `failed` at once: Caddy issues the certificate
     * *because* the first handshake arrives, so the first look almost always
     * fails. It is a failure only when a day has passed without an answer.
     *
     * @return string the ssl status after this look
     */
    public function markSsl(int $id, bool $ok): string
    {
        $row = $this->byId($id);
        $now = date('Y-m-d H:i:s');

        if ($row === null) {
            return '';
        }

        $status = (string) ($row['ssl_status'] ?? 'none');
        $checkedAt = (string) ($row['ssl_checked_at'] ?? '');

        if ($ok) {
            $status = 'issued';
        } elseif ($status === 'issued') {
            // Had one and lost it: that is a real failure, said plainly.
            $status = 'failed';
        } elseif ($status === 'pending') {
            $stale = $checkedAt === '' || strtotime($checkedAt) < time() - 86400;
            $status = $stale ? 'failed' : 'pending';
        }

        $this->db()->update('tenant_domains', [
            'ssl_status' => $status,
            'ssl_checked_at' => $now,
        ], ['id' => $id]);

        return $status;
    }

    /** The console's "ask for the certificate again" (08 §6). */
    public function retrySsl(int $id): bool
    {
        $row = $this->byId($id);

        if ($row === null) {
            return false;
        }

        $this->db()->update('tenant_domains', [
            'ssl_status' => 'pending',
            'ssl_checked_at' => null,
        ], ['id' => $id]);

        return true;
    }

    /**
     * Domains the console has to say something about: served, but with no
     * certificate for more than a day (08 §6).
     *
     * @return list<array<string,mixed>>
     */
    public function sslTrouble(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT d.id, d.host, d.status, d.ssl_status, d.ssl_checked_at, t.tenant_key, t.name
                   FROM tenant_domains d
                   JOIN tenants t ON t.id = d.tenant_id
                  WHERE d.status IN (\'active\',\'verified\')
                    AND d.ssl_status = \'failed\'
                    AND (d.ssl_checked_at IS NULL OR d.ssl_checked_at < DATE_SUB(NOW(), INTERVAL 1 DAY))
               ORDER BY d.id ASC'
            );
        } catch (\Throwable) {
            return [];
        }
    }
}
