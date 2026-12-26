<?php

namespace App\Tests\Tenancy;

use App\Tenancy\LegacyGroupDatabases;
use PHPUnit\Framework\TestCase;

/**
 * 09 §3 (M2) — reading a CI3 customer's branches out of its `database.php`.
 *
 * The file is read as text, so the parsing is testable without a database and
 * without a CI3 installation. What must hold:
 *
 *   • the groups a customer defined are found, `default` is not one of them;
 *   • a group named without the `db_` prefix is the main database renamed, not
 *     a branch;
 *   • the branch database is `<their main database>_<suffix>`;
 *   • the branch key carries the head office's key (two customers both have a
 *     Kofar Guga) and fits the 30 characters a tenant key may have;
 *   • a branch whose database is not on the server is not adopted.
 */
final class LegacyGroupDatabasesTest extends TestCase
{
    private function config(): string
    {
        return <<<'PHP'
        <?php
        $db['default']['database'] = $sp_tenant_db;
        $db['db_kofarguga']['database'] = $sp_tenant_db . '_kofarguga';
        $db['db_duara']['database'] = $sp_tenant_db . '_duara';
        $db['db_jibia']["database"] = $sp_tenant_db . '_jibia';

        foreach (array('db_uba', 'db_dandume') as $sp_group) {
            $db[$sp_group] = $db['default'];
            $db[$sp_group]['database'] = $sp_tenant_db . '_' . str_replace('db_', '', $sp_group);
        }
        PHP;
    }

    public function testItFindsEveryGroupAndNeverDefault(): void
    {
        $groups = LegacyGroupDatabases::groups($this->config());

        self::assertSame(
            [
                'db_dandume' => 'dandume',
                'db_duara' => 'duara',
                'db_jibia' => 'jibia',
                'db_kofarguga' => 'kofarguga',
                'db_uba' => 'uba',
            ],
            $groups,
        );

        self::assertArrayNotHasKey('default', $groups);
    }

    public function testAGroupWithoutThePrefixIsNotABranch(): void
    {
        // `$db['main']` is the main database under another name: there is
        // nothing to branch from.
        $groups = LegacyGroupDatabases::groups("\$db['main']['database'] = \$sp_tenant_db;");

        self::assertSame([], $groups);
    }

    public function testTheBranchDatabaseIsTheHeadOfficeDatabasePlusTheSuffix(): void
    {
        self::assertSame('kyahi_duara', LegacyGroupDatabases::databaseFor('kyahi', 'duara'));
        self::assertSame('kyahi_duara', LegacyGroupDatabases::databaseFor(' Kyahi ', ' Duara '));
    }

    public function testTheBranchKeyCarriesTheHeadOfficeKey(): void
    {
        self::assertSame('acme-duara', LegacyGroupDatabases::keyFor('acme', 'duara'));
        self::assertSame('acme-kofarguga', LegacyGroupDatabases::keyFor('acme', 'kofarguga'));
    }

    public function testTwoCustomersWithTheSameBranchDoNotCollide(): void
    {
        self::assertNotSame(
            LegacyGroupDatabases::keyFor('acme', 'duara'),
            LegacyGroupDatabases::keyFor('globex', 'duara'),
        );
    }

    public function testALongKeyIsTrimmedToThirtyCharacters(): void
    {
        $key = LegacyGroupDatabases::keyFor('a-very-long-head-office-key', 'kofarguga');

        self::assertLessThanOrEqual(30, \strlen($key));
        self::assertStringStartsWith('a-very-long-head-office-key', $key);
    }

    public function testAMissingDatabaseIsNotABranch(): void
    {
        // The customer's config names four branches but only one exists on the
        // server, exactly like `db_uba` in a shop that never opened it.
        $groups = LegacyGroupDatabases::groups($this->config());

        $branches = LegacyGroupDatabases::branches(
            'kyahi',
            $groups,
            static fn (string $database): bool => $database === 'kyahi_duara',
        );

        self::assertSame(['duara' => 'kyahi_duara'], $branches);
    }

    public function testTheOperatorCanNameASubset(): void
    {
        $groups = LegacyGroupDatabases::groups($this->config());
        $exists = static fn (string $database): bool => true;

        // By group name…
        self::assertSame(
            ['duara' => 'kyahi_duara'],
            LegacyGroupDatabases::branches('kyahi', $groups, $exists, ['db_duara']),
        );

        // …or by suffix.
        self::assertSame(
            ['jibia' => 'kyahi_jibia'],
            LegacyGroupDatabases::branches('kyahi', $groups, $exists, ['jibia']),
        );
    }

    /**
     * The shape the parser was written for: four groups defined one by one and
     * three more inside a `foreach` — copied from a customer's CI3 config.
     *
     * It used to read the CI3 tree in this repository; that tree was deleted in
     * F8.2, so the sample now lives here (`git tag ci3-last-tree` has the original
     * `application/config/database.php`). `app:tenant:adopt-group --config=` takes
     * the customer's own copy.
     */
    public function testItReadsACi3ConfigShape(): void
    {
        $config = <<<'PHP'
            $active_group = 'default';
            $db['default']['database'] = 'kyahi';

            $db['db_kofarguga']['database'] = 'kyahi_kofarguga';
            $db['db_duara']['database'] = 'kyahi_duara';
            $db['db_jibia']['database'] = 'kyahi_jibia';
            $db['db_dutsinma']['database'] = 'kyahi_dutsinma';

            foreach (array('db_uba', 'db_dandume', 'db_tumaki') as $sp_group) {
                $db[$sp_group]['database'] = 'kyahi_' . $sp_group;
            }
            PHP;

        $groups = LegacyGroupDatabases::groups($config);

        foreach (['db_kofarguga', 'db_duara', 'db_jibia', 'db_dutsinma', 'db_uba', 'db_dandume', 'db_tumaki'] as $group) {
            self::assertArrayHasKey($group, $groups, $group . ' is a connection group in a CI3 config.');
        }

        self::assertArrayNotHasKey('default', $groups);
    }
}
