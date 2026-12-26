<?php

namespace App\Tests\Tenancy;

use App\Tenancy\TenantSchema;
use PHPUnit\Framework\TestCase;

/**
 * F7.3 — the two rules a migration runner must never lose, proved without a
 * database.
 *
 * 1. A migration file splits into statements only on real `;` — a semicolon
 *    inside a string or a comment is data, not a boundary. The legacy app's
 *    history contains both, and a naive `explode(';')` would cut a business's
 *    data in half.
 *
 * 2. A migration may never drop or truncate a business table. This is the rule
 *    `db_upgrade_010` broke in CI3 (it carried a `DROP TABLE site_setting` and
 *    an insert of one developer's business, so the history replaced a live
 *    shop's name, logo, phone and bank details). `wouldDestroy()` is the guard
 *    the runner consults before recording a file as applied.
 */
final class TenantSchemaTest extends TestCase
{
    private TenantSchema $schema;

    protected function setUp(): void
    {
        // The constructor only stores strings: no connection is opened here.
        $this->schema = new TenantSchema('db', '3306', 'root', 'root', '/app', '/platform');
    }

    public function testASemicolonInsideAStringDoesNotEndAStatement(): void
    {
        $sql = "INSERT INTO `site_setting` (`site_name`) VALUES ('A; B; C');\n"
            . "ALTER TABLE `site_setting` ADD COLUMN `x` INT NOT NULL DEFAULT 0;";

        $statements = $this->schema->statementsFrom($sql);

        self::assertCount(2, $statements);
        self::assertStringContainsString("'A; B; C'", $statements[0]);
        self::assertStringStartsWith('ALTER TABLE', $statements[1]);
    }

    public function testCommentsAreDroppedAndDoNotHideTheStatementAfterThem(): void
    {
        $sql = "-- a comment with a ; in it\n"
            . "/* block ; comment */\n"
            . "SET @has_col := 1;\n"
            . "# hash comment ;\n"
            . "PREPARE stmt FROM @sql;";

        $statements = $this->schema->statementsFrom($sql);

        self::assertCount(2, $statements);
        self::assertStringStartsWith('SET @has_col', $statements[0]);
        self::assertStringStartsWith('PREPARE stmt', $statements[1]);
    }

    public function testAnEscapedQuoteInsideAStringIsNotAClosingQuote(): void
    {
        $sql = "UPDATE `site_setting` SET `site_name` = 'Don''t panic; it works';";

        $statements = $this->schema->statementsFrom($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString("'Don''t panic; it works'", $statements[0]);
    }

    public function testTheDbUpgrade010ShapeIsRefusedBeforeItIsRecorded(): void
    {
        $sql = "DROP TABLE `site_setting`;\n"
            . "INSERT INTO `site_setting` (`site_name`) VALUES ('Someone Else''s Shop');";

        self::assertSame('site_setting', $this->schema->wouldDestroy($sql));
    }

    public function testTruncateOfAProtectedTableIsRefusedToo(): void
    {
        self::assertSame('customers', $this->schema->wouldDestroy('TRUNCATE TABLE `customers`;'));
        self::assertSame('orders', $this->schema->wouldDestroy('truncate orders;'));
    }

    public function testANormalAdditiveMigrationIsAllowed(): void
    {
        $sql = "-- additive\n"
            . "ALTER TABLE `products` ADD COLUMN `wholesale_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00;\n"
            . "UPDATE `products` SET `wholesale_price` = `retail_price` WHERE `wholesale_price` = 0;\n"
            . "DROP TABLE `inventory_backup_041`;";

        // A temporary table a migration creates for its own work is not on the
        // protected list, so dropping it is fine.
        self::assertNull($this->schema->wouldDestroy($sql));
    }
}
