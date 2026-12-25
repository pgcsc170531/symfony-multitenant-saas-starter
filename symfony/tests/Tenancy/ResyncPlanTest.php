<?php

namespace App\Tests\Tenancy;

use App\Tenancy\ResyncPlan;
use PHPUnit\Framework\TestCase;

/**
 * M3 — which tables and columns a T-0 re-copy may touch (09 §4), without a
 * database.
 *
 * "Replace the tenant's tables with the source's" is one DELETE away from
 * destroying something the tenant owns, so each rule has a case:
 *
 *   • the tenant's migration history is never overwritten;
 *   • the logo the adoption rewrote is kept, the rest of `site_setting` follows
 *     the source;
 *   • a column the tenant's migrations added is not written from the source;
 *   • a table only the tenant has is left alone; a table only the source has is
 *     reported, never guessed.
 */
final class ResyncPlanTest extends TestCase
{
    public function testATableInBothIsCopiedWithTheColumnsTheyShare(): void
    {
        $built = ResyncPlan::build(
            ['customers' => ['id', 'fullname', 'email']],
            ['customers' => ['id', 'fullname', 'email', 'loyalty_points']]
        );

        self::assertCount(1, $built['plan']);
        self::assertSame('customers', $built['plan'][0]['table']);
        self::assertSame(['id', 'fullname', 'email'], $built['plan'][0]['columns']);
        self::assertSame([], $built['plan'][0]['preserve']);
    }

    public function testAColumnOnlyTheTenantHasIsLeftToItsDefault(): void
    {
        // `loyalty_points` was added by a migration; the CI3 source has never
        // had it, so the copy must not write it.
        $built = ResyncPlan::build(
            ['products' => ['id', 'name']],
            ['products' => ['id', 'name', 'wholesale_price']]
        );

        self::assertNotContains('wholesale_price', $built['plan'][0]['columns']);
    }

    public function testTheTenantsMigrationHistoryIsNeverOverwritten(): void
    {
        $built = ResyncPlan::build(
            ['schema_migrations' => ['id', 'migration'], 'orders' => ['id']],
            ['schema_migrations' => ['id', 'migration'], 'orders' => ['id']]
        );

        self::assertSame(['orders'], array_column($built['plan'], 'table'));
        self::assertSame('schema_migrations', $built['skipped'][0]['table']);
        self::assertStringContainsString('migration history', $built['skipped'][0]['why']);
    }

    public function testTheTenantsOwnLogoIsKeptButTheRestOfSiteSettingFollowsTheSource(): void
    {
        $built = ResyncPlan::build(
            ['site_setting' => ['id', 'site_name', 'site_logo', 'currency']],
            ['site_setting' => ['id', 'site_name', 'site_logo', 'currency']]
        );

        $step = $built['plan'][0];

        self::assertSame(['id', 'site_name', 'site_logo', 'currency'], $step['columns']);
        self::assertSame(['site_logo'], $step['preserve']);
    }

    public function testALogoTheTenantDoesNotHaveIsNotPreserved(): void
    {
        // No site_logo column in the target: there is nothing to put back.
        $built = ResyncPlan::build(
            ['site_setting' => ['id', 'site_name']],
            ['site_setting' => ['id', 'site_name']]
        );

        self::assertSame([], $built['plan'][0]['preserve']);
    }

    public function testATableOnlyTheTenantHasIsLeftAlone(): void
    {
        $built = ResyncPlan::build(
            ['orders' => ['id']],
            ['orders' => ['id'], 'customer_notes' => ['id', 'note']]
        );

        self::assertSame(['customer_notes'], $built['kept']);
        self::assertSame(['orders'], array_column($built['plan'], 'table'));
    }

    public function testATableOnlyTheSourceHasIsReportedNotGuessed(): void
    {
        $built = ResyncPlan::build(
            ['orders' => ['id'], 'old_log' => ['id']],
            ['orders' => ['id']]
        );

        self::assertSame(['orders'], array_column($built['plan'], 'table'));
        self::assertSame('old_log', $built['skipped'][0]['table']);
        self::assertStringContainsString('no such table', $built['skipped'][0]['why']);
    }

    public function testATableWithoutAColumnInCommonIsSkipped(): void
    {
        $built = ResyncPlan::build(
            ['orders' => ['id', 'grandtotal']],
            ['orders' => ['something_else']]
        );

        self::assertSame([], $built['plan']);
        self::assertSame('no column in common', $built['skipped'][0]['why']);
    }

    public function testNothingInCommonPlansNothing(): void
    {
        $built = ResyncPlan::build(['orders' => ['id']], ['customers' => ['id']]);

        self::assertSame([], $built['plan']);
        self::assertSame(['customers'], $built['kept']);
    }
}
