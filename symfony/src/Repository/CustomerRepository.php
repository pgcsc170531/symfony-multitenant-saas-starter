<?php

namespace App\Repository;

use App\Domain\CustomerBalance;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Customers and their account position.
 *
 * The list is the busiest screen in the product, so the totals for EVERY customer
 * come from three grouped queries (carry, orders, ledger) instead of one query per
 * row — the same shape the CI3 model uses, at the same cost.
 *
 * The search term always travels as a bound parameter; nothing is concatenated
 * into SQL. (`email` may be missing on drifted installs, so it is scanned only
 * when the column exists.)
 */
final class CustomerRepository
{
    /** @var array<string,bool> */
    private array $customerColumns = [];

    private bool $customerColumnsLoaded = false;

    private bool $ledgerExists = false;

    private bool $ledgerLiveColumn = false;

    private bool $carryExists = false;

    private ?array $carries = null;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* ------------------------------------------------------------------ schema */

    public function hasColumn(string $column): bool
    {
        if (!$this->customerColumnsLoaded) {
            $this->customerColumnsLoaded = true;
            $this->customerColumns = [];

            try {
                foreach ($this->db()->createSchemaManager()->listTableColumns('customers') as $name => $_) {
                    $this->customerColumns[strtolower((string) $name)] = true;
                }
            } catch (\Throwable) {
                $this->customerColumns = [];
            }
        }

        return isset($this->customerColumns[strtolower($column)]);
    }

    private function ledgerReady(): void
    {
        try {
            $sm = $this->db()->createSchemaManager();
            $this->ledgerExists = $sm->tablesExist(['customer_ledger']);

            if ($this->ledgerExists) {
                foreach ($sm->listTableColumns('customer_ledger') as $name => $_) {
                    if (strtolower((string) $name) === 'deleted_at') {
                        $this->ledgerLiveColumn = true;
                    }
                }
            }

            $this->carryExists = $sm->tablesExist(['customer_balance_carry']);
        } catch (\Throwable) {
            $this->ledgerExists = $this->carryExists = $this->ledgerLiveColumn = false;
        }
    }

    /* -------------------------------------------------------------------- reads */

    /**
     * @return array<int,object> customer_id => carry row (customer_id, carry_amount, order_id_mark)
     */
    public function carries(): array
    {
        if ($this->carries !== null) {
            return $this->carries;
        }

        $this->ledgerReady();
        $this->carries = [];

        if (!$this->carryExists) {
            return $this->carries;
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT customer_id, carry_amount, order_id_mark, carried_datetime, ledger_entry_id
                   FROM customer_balance_carry WHERE deleted_at IS NULL'
            );
        } catch (\Throwable) {
            return $this->carries;
        }

        foreach ($rows as $row) {
            $this->carries[(int) $row['customer_id']] = (object) $row;
        }

        return $this->carries;
    }

    public function carry(int $customerId): ?object
    {
        return $this->carries()[$customerId] ?? null;
    }

    /**
     * Every customer's position, keyed by customer id.
     *
     * @return array<int,array<string,float|int>>
     */
    public function totals(): array
    {
        $out = [];

        foreach ($this->carries() as $id => $carry) {
            $out[$id] = CustomerBalance::blank();
            $out[$id]['carry'] = (float) $carry->carry_amount;
        }

        // 1. Unpaid orders, grouped. The WHERE is the ported carry rule.
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT o.customer_id, COUNT(*) AS n,'
                . ' COALESCE(SUM(' . CustomerBalance::ORDER_DUE_AMOUNT . '), 0) AS due'
                . ' FROM orders o ' . CustomerBalance::CARRY_JOIN
                . " WHERE o.status = '1' AND (" . CustomerBalance::ORDERS_DUE . ')'
                . ' GROUP BY o.customer_id'
            );

            foreach ($rows as $row) {
                $id = (int) $row['customer_id'];
                $out[$id] ??= CustomerBalance::blank();
                $out[$id]['orders'] = (int) $row['n'];
                $out[$id]['orders_due'] = (float) $row['due'];
            }
        } catch (\Throwable) {
            // An install without `orders` is not a shop; carry on with what we have.
        }

        // 2. Ledger debits/credits.
        $this->ledgerReady();

        if ($this->ledgerExists) {
            try {
                $live = $this->ledgerLiveColumn ? ' AND deleted_at IS NULL' : '';
                $rows = $this->db()->fetchAllAssociative(
                    'SELECT customer_id, COUNT(*) AS n,'
                    . " COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,"
                    . " COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits"
                    . ' FROM customer_ledger WHERE 1 = 1' . $live
                    . ' GROUP BY customer_id'
                );

                foreach ($rows as $row) {
                    $id = (int) $row['customer_id'];
                    $out[$id] ??= CustomerBalance::blank();
                    $out[$id]['ledger_rows'] = (int) $row['n'];
                    $out[$id]['ledger_debits'] = (float) $row['debits'];
                    $out[$id]['ledger_credits'] = (float) $row['credits'];
                }
            } catch (\Throwable) {
                // ignore: the ledger is additive
            }
        }

        foreach ($out as $id => $parts) {
            $out[$id]['balance'] = CustomerBalance::balance($parts);
        }

        return $out;
    }

    /** @return array<string,float|int> */
    public function totalsOne(int $customerId): array
    {
        $all = $this->totals();

        return $all[$customerId] ?? CustomerBalance::blank();
    }

    /**
     * Every customer who is not settled, with their name — the debtors list and
     * the depositors list are both cut from this, so a list can never disagree
     * with the total printed under it.
     *
     * Positive balance = the customer owes the shop; negative = the shop holds
     * their money (a deposit).
     *
     * @return array<int,array{id:int, fullname:string, mobile:string, balance:float}>
     */
    public function balances(): array
    {
        $totals = $this->totals();

        if ($totals === []) {
            return [];
        }

        /*
         * Walk the TOTALS, not the customers table: a carried balance can outlive
         * its customer row (the legacy data has such rows). Such an account still
         * owes the money and must appear — without its name — or the list would not
         * add up to the figure printed under it.
         */
        $names = [];

        try {
            foreach ($this->db()->fetchAllAssociative('SELECT id, fullname, mobile FROM customers') as $row) {
                $names[(int) $row['id']] = [
                    'fullname' => (string) $row['fullname'],
                    'mobile' => (string) ($row['mobile'] ?? ''),
                ];
            }
        } catch (\Throwable) {
            // names stay empty: the balances are still right
        }

        $out = [];

        foreach ($totals as $id => $parts) {
            $balance = (float) ($parts['balance'] ?? 0);

            if (CustomerBalance::isSettled($balance)) {
                continue;
            }

            $out[] = [
                'id' => (int) $id,
                'fullname' => $names[(int) $id]['fullname'] ?? '',
                'mobile' => $names[(int) $id]['mobile'] ?? '',
                'balance' => $balance,
            ];
        }

        return $out;
    }

    /**
     * One page of customers.
     *
     * The POS walk-in account sorts FIRST even while paging, because it is a real
     * account with real sales and it must never drift to page 3 as customers are
     * added. (Same rule as `Pos::loadCustomer` and `Customers_model`.)
     *
     * @return array<int,array<string,mixed>>
     */
    public function page(?string $term, int $limit, int $offset): array
    {
        $term = trim((string) $term);
        [$where, $params] = $this->searchClause($term);
        $defaultId = $this->setting->defaultCustomerId();

        // The walk-in account sorts first **in the query**, not after the page
        // was cut: sorting the page in PHP only puts it first on the page its
        // id happens to fall on, so as customers are added the till's own
        // account drifts off page 1 (and the picker that looks for it there
        // reports the shop has none).
        $first = $defaultId > 0 ? 'CASE WHEN id = ' . $defaultId . ' THEN 0 ELSE 1 END, ' : '';

        $sql = 'SELECT * FROM customers' . $where . ' ORDER BY ' . $first . 'id DESC'
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        $totals = $this->totals();

        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $position = $totals[$id] ?? CustomerBalance::blank();

            $row['id'] = $id;
            $row['is_walk_in'] = $defaultId > 0 && $id === $defaultId;
            $row['balance'] = $position['balance'];
            $out[] = $row;
        }

        return $out;
    }

    public function count(?string $term): int
    {
        [$where, $params] = $this->searchClause(trim((string) $term));

        try {
            return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM customers' . $where, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * EVERY customer matching the term — the export must not be the page the
     * operator happens to be looking at (the legacy `exportCustomer` also took
     * the whole table; here the search box finally counts for something).
     *
     * One grouped sub-query supplies the order count and the total spent, so the
     * export is three statements' worth of work whatever the customer count. The
     * legacy ran a query per customer.
     *
     * Ordered by name, like the legacy report: an export is read, not scrolled.
     *
     * @return array<int,array<string,mixed>> id, fullname, email, mobile, orders, spent
     */
    public function all(?string $term = null): array
    {
        [$where, $params] = $this->searchClause(trim((string) $term));

        $sql = 'SELECT c.id, c.fullname, c.email, c.mobile,'
            . ' COALESCE(o.orders, 0) AS orders, COALESCE(o.spent, 0) AS spent'
            . ' FROM customers c'
            . ' LEFT JOIN (SELECT customer_id, COUNT(*) AS orders, COALESCE(SUM(grandtotal), 0) AS spent'
            . '   FROM orders GROUP BY customer_id) o ON o.customer_id = c.id'
            . $where
            . ' ORDER BY c.fullname ASC, c.id ASC';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'fullname' => (string) $row['fullname'],
            'email' => (string) ($row['email'] ?? ''),
            'mobile' => (string) ($row['mobile'] ?? ''),
            'orders' => (int) $row['orders'],
            'spent' => (float) $row['spent'],
        ], $rows);
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function searchClause(string $term): array
    {
        if ($term === '') {
            return ['', []];
        }

        $like = '%' . $term . '%';
        $parts = ['fullname LIKE ?', 'mobile LIKE ?'];
        $params = [$like, $like];

        if ($this->hasColumn('email')) {
            $parts[] = 'email LIKE ?';
            $params[] = $like;
        }

        return [' WHERE (' . implode(' OR ', $parts) . ')', $params];
    }

    public function find(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM customers WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function emailTaken(string $email, int $exceptId = 0): bool
    {
        if ($email === '' || !$this->hasColumn('email')) {
            return false;
        }

        try {
            return (bool) $this->db()->fetchOne(
                'SELECT 1 FROM customers WHERE email = ? AND id <> ? LIMIT 1',
                [$email, $exceptId]
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /* ------------------------------------------------------------------- writes */

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        // `current_balance`, `branch` and `shop_access_status` are NOT NULL with no
        // default on real installs; omitting them is what made the legacy add fail
        // with error 1364. A new customer starts settled, at head office, with no
        // online-store access.
        $data['current_balance'] = 0;

        if ($this->hasColumn('branch')) {
            $data['branch'] = 0;
        }
        if ($this->hasColumn('shop_access_status')) {
            $data['shop_access_status'] = 'none';
        }
        if ($this->hasColumn('shop_password_is_temp')) {
            $data['shop_password_is_temp'] = 0;
        }

        $this->db()->insert('customers', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('customers', $data, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db()->delete('customers', ['id' => $id]);
    }
}
