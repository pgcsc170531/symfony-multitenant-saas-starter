<?php

namespace App\Tenancy;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The registry: host → tenant, and the landlord database connection.
 *
 * Faithful port of `application/libraries/Tenancy/TenantResolver.php` +
 * `LandlordDb.php`. The precedence rules are NOT to be "improved":
 *
 *   1. the base domain itself is never a tenant;
 *   2. a registered exact host (custom domain in `tenant_domains`) wins — but
 *      only while its `status` is `active`: a `pending` or `failed` custom
 *      domain is a 404, never a half-working shop (08 §3);
 *   3. otherwise a single subdomain label is the tenant key;
 *   4. unknown host → null (caller answers a neutral 404);
 *   5. only active/suspended/provisioning tenants may reach the app.
 */
final class Registry
{
    private ?Connection $landlord = null;

    /** @var array<string, ?Connection> connections already built */
    private array $tenantConnections = [];

    public function __construct(
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_DB_HOST)%')] private readonly string $dbHost,
        #[Autowire('%env(SP_DB_PORT)%')] private readonly string $dbPort,
        #[Autowire('%env(SP_DB_USER)%')] private readonly string $dbUser,
        #[Autowire('%env(SP_DB_PASS)%')] private readonly string $dbPass,
        #[Autowire('%env(SP_LANDLORD_DB)%')] private readonly string $landlordDb,
    ) {
    }

    /**
     * @return Tenant|null null when the host is not a tenant (or not serviceable)
     *
     * @throws RegistryUnavailableException when the registry cannot be reached —
     *                                      the caller fails closed with a 503
     */
    public function byHost(string $host): ?Tenant
    {
        $host = strtolower(trim(explode(':', $host)[0]));

        $row = $this->fetchOne(
            // An agency is served on its platform host only: a domain row that
            // somehow exists for one never resolves (owner decision 2026-12-25).
            'SELECT t.tenant_key, t.name, t.db_name, t.status, t.kind
               FROM tenant_domains d
               JOIN tenants t ON t.id = d.tenant_id
              WHERE d.host = ? AND d.status = \'active\'
                AND (t.kind <> \'agency\' OR d.host = CONCAT(t.tenant_key, \'.\', ?))',
            [$host, strtolower(trim($this->baseDomain, '.'))]
        );

        if ($row === null) {
            $key = self::subdomainKey($host, $this->baseDomain);
            if ($key === null) {
                return null;
            }

            $row = $this->fetchOne(
                'SELECT tenant_key, name, db_name, status, kind FROM tenants WHERE tenant_key = ?',
                [$key]
            );
        }

        if ($row === null) {
            return null;
        }

        $tenant = new Tenant(
            (string) $row['tenant_key'],
            (string) $row['name'],
            (string) $row['db_name'],
            (string) $row['status'],
            $host,
            (string) ($row['kind'] ?? 'business')
        );

        return $tenant->isServiceable() ? $tenant : null;
    }

    /** The demo tenant — bare domain, CLI and tests (same rule as CI3's TenantBoot). */
    public function demo(string $key, string $fallbackDb): Tenant
    {
        $row = $this->fetchOne(
            'SELECT tenant_key, name, db_name, status, kind FROM tenants WHERE tenant_key = ?',
            [$key]
        );

        if ($row === null) {
            // A registry without the demo row must still boot: CI3 falls back to
            // the single-install database in exactly this situation.
            return new Tenant($key, 'Demo', $fallbackDb, 'active', $this->baseDomain);
        }

        return new Tenant(
            (string) $row['tenant_key'],
            (string) $row['name'],
            (string) $row['db_name'],
            (string) $row['status'],
            $this->baseDomain,
            (string) ($row['kind'] ?? 'business')
        );
    }

    /** A connection to one tenant database, memoised per db name. */
    public function connectionFor(string $dbName): Connection
    {
        if (!isset($this->tenantConnections[$dbName])) {
            $this->tenantConnections[$dbName] = DriverManager::getConnection($this->params($dbName));
        }

        return $this->tenantConnections[$dbName];
    }

    /**
     * 08 §4 — the host a business's platform subdomain should 301 to, if it has
     * made one of its own domains the main address AND that domain is served
     * with a certificate.
     *
     * One lookup, and only ever for a platform subdomain: a shop that has not
     * attached a domain of its own costs nothing on every request.
     *
     * @return array<string,mixed>|null the `tenant_domains` row
     */
    public function primaryCustomDomain(string $tenantKey): ?array
    {
        return $this->fetchOne(
            'SELECT d.host, d.status, d.ssl_status
               FROM tenant_domains d
               JOIN tenants t ON t.id = d.tenant_id
              WHERE t.tenant_key = ?
                AND d.is_primary = 1
                AND d.status = \'active\'
                AND d.ssl_status = \'issued\'
                AND d.host <> CONCAT(t.tenant_key, \'.\', ?)
              ORDER BY d.id DESC
              LIMIT 1',
            [$tenantKey, strtolower(trim($this->baseDomain, '.'))]
        );
    }

    public function landlordConnection(): Connection
    {
        if ($this->landlord === null) {
            $this->landlord = DriverManager::getConnection($this->params($this->landlordDb));
        }

        return $this->landlord;
    }

    /**
     * "acme.localhost" + "localhost" -> "acme"; "a.b.localhost" -> null.
     * Ported verbatim from TenantResolver::subdomainKey.
     */
    public static function subdomainKey(string $host, string $base): ?string
    {
        if ($base === '' || $host === $base) {
            return null;
        }

        $suffix = '.' . $base;
        $len = \strlen($suffix);

        if (substr($host, -$len) !== $suffix) {
            return null;
        }

        $key = substr($host, 0, -$len);

        if ($key === '' || str_contains($key, '.')) {
            return null;
        }

        return preg_match('/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/', $key) === 1 ? $key : null;
    }

    /** @return array<string,mixed>|null */
    private function fetchOne(string $sql, array $params): ?array
    {
        try {
            $row = $this->landlordConnection()->fetchAssociative($sql, $params);
        } catch (\Throwable $e) {
            throw new RegistryUnavailableException('The registry could not be read.', 0, $e);
        }

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed> */
    private function params(string $dbName): array
    {
        return [
            'dbname' => $dbName,
            'user' => $this->dbUser,
            'password' => $this->dbPass,
            'host' => $this->dbHost,
            'port' => (int) $this->dbPort,
            'driver' => 'pdo_mysql',
            'charset' => 'utf8mb4',
            // DBAL 4 only accepts its own platform-version spelling. The
            // MariaDB banner ("10.11.20-MariaDB-ubu2204") is NOT valid, and an
            // invalid value makes createSchemaManager() throw — every
            // tableExists() then returns false through the caller's catch, which
            // silently disabled the permission map (F1.3 found this).
            'serverVersion' => 'mariadb-10.11.20',
        ];
    }
}
