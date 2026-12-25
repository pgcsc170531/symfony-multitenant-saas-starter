<?php

declare(strict_types=1);

namespace App\Tests\Golden;

use App\Repository\InventoryRepository;
use App\Repository\LedgerRepository;
use App\Repository\PnlRepository;
use App\Repository\SettingRepository;
use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/**
 * F8.1 — the golden figures (00-PLAN.md §7): the numbers a shop acts on, said
 * twice — once by the application and once by SQL written here.
 *
 * What is locked, and why each one is on the list:
 *
 *   • **customer balance** — the carry rule is the subtlest money rule in the
 *     product: money recorded once freezes what the previous software said the
 *     customer owed (`customer_balance_carry`), and only orders *after* that
 *     mark count. Get it wrong and a shop either chases a paid debt or forgets
 *     one. Every customer with a money row is checked, both branches.
 *   • **stock on hand** — one figure per product, summed across the outlets
 *     that still exist. A retired outlet's leftovers are not stock.
 *   • **P&L window totals** — sales minus returns, tax, and running costs over
 *     a month: the three figures the report headline is made of.
 *
 * The oracle is deliberately **plain SQL in this file**, not the constants the
 * repositories use: a change to the app's own fragments must fail here.
 *
 * It needs the dev stack (the demo tenant's database). There is no silent skip:
 * if the database cannot be reached the gate is red, because a golden suite that
 * quietly passes without comparing anything is worse than no suite.
 */
final class FiguresTest extends TestCase
{
    private TenantContext $tenant;
    private Connection $db;
    private SettingRepository $setting;

    protected function setUp(): void
    {
        $env = static function (string $name, string $default): string {
            $value = getenv($name);

            return $value === false || $value === '' ? $default : $value;
        };

        $registry = new Registry(
            'localhost',
            $env('SP_DB_HOST', 'db'),
            $env('SP_DB_PORT', '3306'),
            $env('SP_DB_USER', 'salepoint'),
            $env('SP_DB_PASS', 'salepoint'),
            $env('SP_LANDLORD_DB', 'sp_landlord')
        );

        try {
            $tenant = $registry->byHost('demo.localhost');
        } catch (\Throwable $e) {
            self::fail('The golden figures need the dev stack (docker compose up -d): ' . $e->getMessage());
        }

        if ($tenant === null) {
            self::fail('The registry has no `demo` tenant — the golden figures are computed on it.');
        }

        $this->tenant = new TenantContext($registry);
        $this->tenant->set($tenant);
        $this->db = $this->tenant->db();
        $this->setting = new SettingRepository($this->tenant);
    }

    /* ---------------------------------------------------------------- the ledger */

    public function testEveryCustomerBalanceIsWhatSqlSays(): void
    {
        $ledger = new LedgerRepository($this->tenant, $this->setting);
        $walkIn = $this->walkInCustomerId();

        $ids = $this->db->fetchFirstColumn(
            'SELECT DISTINCT customer_id FROM (
                 SELECT customer_id FROM orders WHERE customer_id > 0
                 UNION
                 SELECT customer_id FROM customer_ledger WHERE customer_id > 0
             ) money ORDER BY customer_id'
        );

        self::assertNotEmpty($ids, 'the demo tenant has no money rows: the golden figures would prove nothing');

        $carried = 0;
        $legacy = 0;

        foreach ($ids as $id) {
            $customerId = (int) $id;
            $expected = $this->expectedBalance($customerId, $walkIn);
            $actual = $ledger->balance($customerId);

            self::assertSame(
                $expected,
                $actual,
                'customer #' . $customerId . ' — the app says ' . $actual . ', SQL says ' . $expected
            );

            if ($this->carryRow($customerId) !== null) {
                $carried++;
            } else {
                $legacy++;
            }
        }

        // Both branches of the carry rule must be exercised, or the loop above
        // is only checking half the rule.
        self::assertGreaterThan(0, $carried, 'no carried customer in the fixture: the carry branch is untested');
        self::assertGreaterThan(0, $legacy, 'every customer is carried: the legacy branch is untested');
    }

    public function testTheWalkInAccountOwesAndIsOwedNothing(): void
    {
        $walkIn = $this->walkInCustomerId();

        if ($walkIn === 0) {
            self::markTestSkipped('This tenant has no walk-in account configured.');
        }

        self::assertSame(0.0, (new LedgerRepository($this->tenant, $this->setting))->balance($walkIn));
    }

    /* ------------------------------------------------------------------- stock */

    public function testStockOnHandIsWhatSqlSays(): void
    {
        $inventory = new InventoryRepository($this->tenant, $this->setting);

        // The stock-level table: one row per product, the summed quantity.
        $rows = $inventory->page('', 5000, 0, null);
        $byCode = [];

        foreach ($rows as $row) {
            $byCode[(string) $row['code']] = (float) $row['qty'];
        }

        $expected = [];

        foreach ($this->db->fetchAllAssociative(
            'SELECT i.product_code AS code, SUM(i.qty) AS qty
               FROM inventory i
               JOIN outlets o ON o.id = i.outlet_id
           GROUP BY i.product_code'
        ) as $row) {
            $expected[(string) $row['code']] = (float) $row['qty'];
        }

        $products = $this->db->fetchFirstColumn('SELECT code FROM products');

        self::assertNotEmpty($products, 'the demo tenant has no products: the stock figure would prove nothing');

        foreach ($products as $code) {
            $code = (string) $code;

            self::assertSame(
                round($expected[$code] ?? 0.0, 4),
                round($byCode[$code] ?? 0.0, 4),
                'product ' . $code . ' — the stock-level table and SUM(inventory.qty) disagree'
            );
        }

        // No row may appear in the table that is not a product (a removed
        // product's stock is not stock).
        self::assertSame([], array_values(array_diff(array_keys($byCode), array_map('strval', $products))));
    }

    /* --------------------------------------------------------------------- P&L */

    public function testThePnlHeadlineIsWhatSqlSays(): void
    {
        $from = date('Y-m-01 00:00:00');
        $to = date('Y-m-t 23:59:59');

        $report = (new PnlRepository($this->tenant))->report($from, $to);
        $totals = $report['totals'];

        $expected = $this->db->fetchAssociative(
            "SELECT
                COALESCE(SUM(CASE WHEN status = '1' THEN grandtotal
                                  WHEN status = '2' THEN -1 * ABS(grandtotal)
                                  ELSE 0 END), 0) AS grand,
                COALESCE(SUM(CASE WHEN status = '1' THEN tax
                                  WHEN status = '2' THEN -1 * ABS(tax)
                                  ELSE 0 END), 0) AS tax
               FROM orders
              WHERE status IN ('1','2') AND ordered_datetime >= ? AND ordered_datetime <= ?",
            [$from, $to]
        );

        self::assertSame(round((float) $expected['grand'], 2), round((float) $totals['grand'], 2), 'P&L takings');
        self::assertSame(round((float) $expected['tax'], 2), round((float) $totals['tax'], 2), 'P&L tax');

        $expenses = (float) $this->db->fetchOne(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses
              WHERE status = '1' AND date >= ? AND date <= ?",
            [substr($from, 0, 10), substr($to, 0, 10)]
        );

        self::assertSame(round($expenses, 2), round((float) $totals['expenses'], 2), 'P&L running costs');

        // And the headline is built from the two figures above, not beside them.
        self::assertSame(
            round((float) $totals['margin'] - (float) $totals['expenses'], 2),
            round((float) $totals['net'], 2),
            'net is margin minus running costs'
        );
    }

    /* ------------------------------------------------------------------ oracle */

    /**
     * The balance, worked out the long way from the tables.
     *
     * `balance = carry + unpaid orders + ledger debits − ledger credits` — with
     * the two branches the product defines: once a customer has a carry row
     * only orders *after* its mark count, and before that only unpaid ones
     * (`vt_status = '0'`). An over-paid sale contributes zero, never a credit.
     */
    private function expectedBalance(int $customerId, int $walkIn): float
    {
        if ($walkIn > 0 && $customerId === $walkIn) {
            return 0.0;
        }

        $carry = $this->carryRow($customerId);

        if ($carry !== null) {
            $due = (float) $this->db->fetchOne(
                'SELECT COALESCE(SUM(GREATEST(grandtotal - COALESCE(paid_amt, 0), 0)), 0)
                   FROM orders
                  WHERE customer_id = ? AND status = \'1\' AND id > ?',
                [$customerId, (int) $carry['order_id_mark']]
            );
            $carryAmount = (float) $carry['carry_amount'];
        } else {
            $due = (float) $this->db->fetchOne(
                'SELECT COALESCE(SUM(GREATEST(grandtotal - COALESCE(paid_amt, 0), 0)), 0)
                   FROM orders
                  WHERE customer_id = ? AND status = \'1\' AND vt_status = \'0\'',
                [$customerId]
            );
            $carryAmount = 0.0;
        }

        $ledger = $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,
                    COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits
               FROM customer_ledger
              WHERE customer_id = ? AND deleted_at IS NULL",
            [$customerId]
        );

        return round(
            $carryAmount + $due
            + (float) ($ledger['debits'] ?? 0) - (float) ($ledger['credits'] ?? 0),
            2
        );
    }

    /** @return array<string,mixed>|null the customer's live carry row */
    private function carryRow(int $customerId): ?array
    {
        // A reversed carry (deleted_at set) means the legacy rule is back in force.
        $row = $this->db->fetchAssociative(
            'SELECT carry_amount, order_id_mark FROM customer_balance_carry
              WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1',
            [$customerId]
        );

        return \is_array($row) ? $row : null;
    }

    /** The counter account the till falls back to (`site_setting.default_customer_id`). */
    private function walkInCustomerId(): int
    {
        try {
            return (int) $this->db->fetchOne('SELECT default_customer_id FROM site_setting LIMIT 1');
        } catch (\Throwable) {
            return 0;
        }
    }
}
