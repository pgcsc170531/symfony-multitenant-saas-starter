<?php

declare(strict_types=1);

namespace App\Tests\Isolation;

use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use PHPUnit\Framework\TestCase;

/**
 * F8.1 — the isolation sweep (00-PLAN.md §7): one request can never read
 * another business's books.
 *
 * The HTTP half is walked by `tests/e2e/parity-suites.spec.ts` (a shop host
 * serves that shop, an unknown host is a 404). This half is the code the HTTP
 * request lands on, and it is where a leak would start:
 *
 *   • the **host decides the tenant** — exact custom domain first, then one
 *     subdomain label; anything else is *no tenant*, never a default;
 *   • a tenant's **connection** is that tenant's database, and two tenants are
 *     two different connections (the memoised one is keyed by the database);
 *   • **nothing else opens a connection**: `DriverManager::getConnection` has
 *     exactly one caller in the application (`Registry`), so there is no
 *     second road into a database to forget about.
 *
 * It reads the dev registry, like the golden figures do: there is no silent
 * skip. The tenants used here (`demo`, `acme`) are the two the seeded registry
 * always has.
 */
final class TenantIsolationTest extends TestCase
{
    private Registry $registry;

    protected function setUp(): void
    {
        $env = static function (string $name, string $default): string {
            $value = getenv($name);

            return $value === false || $value === '' ? $default : $value;
        };

        $this->registry = new Registry(
            'localhost',
            $env('SP_DB_HOST', 'db'),
            $env('SP_DB_PORT', '3306'),
            $env('SP_DB_USER', 'salepoint'),
            $env('SP_DB_PASS', 'salepoint'),
            $env('SP_LANDLORD_DB', 'sp_landlord')
        );

        try {
            $this->registry->landlordConnection()->fetchOne('SELECT 1');
        } catch (\Throwable $e) {
            self::fail('The isolation sweep needs the dev stack (docker compose up -d): ' . $e->getMessage());
        }
    }

    public function testTheHostDecidesTheTenant(): void
    {
        $demo = $this->registry->byHost('demo.localhost');
        $acme = $this->registry->byHost('acme.localhost');

        self::assertNotNull($demo, 'demo.localhost must resolve');
        self::assertNotNull($acme, 'acme.localhost must resolve');
        self::assertSame('demo', $demo->key);
        self::assertSame('acme', $acme->key);
        self::assertNotSame($demo->dbName, $acme->dbName, 'two businesses, two databases');

        // A host with no tenant is no tenant — never a default, never a
        // neighbour: this is the rule that makes an unknown domain a 404.
        self::assertNull($this->registry->byHost('no-such-shop.localhost'));
        self::assertNull($this->registry->byHost('deep.demo.localhost'), 'two labels is not a tenant key');
        self::assertNull($this->registry->byHost(''));

        // Hostnames are case-insensitive and may carry a port.
        self::assertSame('demo', $this->registry->byHost('DEMO.LocalHost:8091')?->key);
    }

    public function testEachTenantGetsItsOwnConnection(): void
    {
        $demo = $this->registry->byHost('demo.localhost');
        $acme = $this->registry->byHost('acme.localhost');

        self::assertNotNull($demo);
        self::assertNotNull($acme);

        $demoDb = $this->registry->connectionFor($demo->dbName);
        $acmeDb = $this->registry->connectionFor($acme->dbName);

        self::assertNotSame($demoDb, $acmeDb, 'one connection object cannot serve two businesses');
        self::assertSame($demo->dbName, (string) $demoDb->getDatabase());
        self::assertSame($acme->dbName, (string) $acmeDb->getDatabase());

        // Asking twice is the same connection (memoised per database name, not
        // per request) — the thing that must NOT happen is one name handing back
        // the other's connection.
        self::assertSame($demoDb, $this->registry->connectionFor($demo->dbName));
        self::assertSame($acmeDb, $this->registry->connectionFor($acme->dbName));
    }

    public function testATenantContextReadsItsOwnBusinessAndOnlyItsOwn(): void
    {
        $demo = $this->registry->byHost('demo.localhost');
        $acme = $this->registry->byHost('acme.localhost');

        self::assertNotNull($demo);
        self::assertNotNull($acme);

        $context = new TenantContext($this->registry);
        $context->set($demo);

        $demoName = (string) $context->db()->fetchOne('SELECT site_name FROM site_setting LIMIT 1');

        $context->set($acme);

        $acmeName = (string) $context->db()->fetchOne('SELECT site_name FROM site_setting LIMIT 1');

        self::assertNotSame('', $demoName);
        self::assertNotSame('', $acmeName);
        self::assertNotSame($demoName, $acmeName, 'the same query on two tenants returned one business twice');
    }

    public function testNoOtherCodeOpensAConnection(): void
    {
        // One road in. A second `getConnection()` anywhere in the application is
        // a database nobody's tenant context chose.
        $root = \dirname(__DIR__, 2) . '/src';
        $offenders = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            if (str_ends_with($file->getPathname(), '/Tenancy/Registry.php')) {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            if (preg_match('/DriverManager::getConnection|new\\s+\\\\?Doctrine\\\\DBAL\\\\Connection/', $code) === 1) {
                $offenders[] = substr($file->getPathname(), \strlen($root) + 1);
            }
        }

        self::assertSame([], $offenders, 'these files open their own database connection');
    }

    public function testATenantKeyNeverReachesAnotherTenantByPrefix(): void
    {
        // `sp_demo` and `sp_demo2` are two businesses; a `LIKE`-style matching of
        // the database name would read both. The registry looks tenants up by
        // exact key.
        $row = $this->registry->byHost('demo.localhost');

        self::assertNotNull($row);
        self::assertSame('demo', $row->key);

        $registry = $this->registry->landlordConnection();
        $tenants = (int) $registry->fetchOne("SELECT COUNT(*) FROM tenants WHERE tenant_key LIKE 'demo%'");

        // Whether or not a `demo2` exists is not the point; the point is that the
        // lookup above returned exactly one tenant for `demo.localhost`.
        self::assertGreaterThanOrEqual(1, $tenants);
        self::assertSame($row->dbName, (string) $registry->fetchOne('SELECT db_name FROM tenants WHERE tenant_key = ?', ['demo']));
    }
}
