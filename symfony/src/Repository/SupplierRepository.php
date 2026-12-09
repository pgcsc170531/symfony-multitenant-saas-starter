<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * Suppliers — who the shop buys from, and what it still owes them.
 *
 * Ported from `Setting::suppliers()` + `Setting_model` + the `supplier_ledger`
 * helpers. The money rule is the ledger's, unchanged:
 *
 *   balance = Σ debits (goods received) − Σ credits (payments made)
 *
 * A supplier with no ledger rows has no account yet and reads "—", not "0.00";
 * that distinction is what tells a shopkeeper "we never bought from them" from
 * "we have settled up".
 */
final class SupplierRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /** @return list<array<string,mixed>> */
    public function page(string $search, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($search);

        return $this->db()->fetchAllAssociative(
            'SELECT * FROM suppliers ' . $where . '
              ORDER BY name ASC
                 LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(string $search): int
    {
        [$where, $params] = $this->where($search);

        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM suppliers ' . $where, $params);
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(string $search): array
    {
        if ($search === '') {
            return ['', []];
        }

        return [
            'WHERE name LIKE ? OR email LIKE ? OR tel LIKE ?',
            ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%'],
        ];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM suppliers WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function active(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name, email, address, tel, fax, tax FROM suppliers WHERE status = '1' ORDER BY name ASC"
        );
    }

    public function ledgerReady(): bool
    {
        try {
            $this->db()->fetchOne('SELECT 1 FROM supplier_ledger LIMIT 1');
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Every supplier's balance, keyed by id. Missing means "no account yet".
     *
     * @return array<int,float>
     */
    public function balances(): array
    {
        if (!$this->ledgerReady()) {
            return [];
        }

        $rows = $this->db()->fetchAllAssociative(
            "SELECT supplier_id,
                    SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) AS balance
               FROM supplier_ledger
           GROUP BY supplier_id"
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['supplier_id']] = round((float) $row['balance'], 2);
        }

        return $out;
    }

    /**
     * The four headline cards above the table.
     *
     * @return array<string,mixed>
     */
    public function overview(): array
    {
        $counts = $this->db()->fetchAssociative(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = '1' THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status <> '1' THEN 1 ELSE 0 END) AS inactive
               FROM suppliers"
        ) ?? [];

        $balances = $this->balances();

        $payable = 0.0;
        $advances = 0.0;
        $advanceCount = 0;
        $owingCount = 0;
        $highest = 0.0;
        $highestId = 0;

        foreach ($balances as $id => $balance) {
            if ($balance > 0) {
                $payable += $balance;
                $owingCount++;

                if ($balance > $highest) {
                    $highest = $balance;
                    $highestId = $id;
                }
            } elseif ($balance < 0) {
                $advances += abs($balance);
                $advanceCount++;
            }
        }

        $highestName = '';

        if ($highestId > 0) {
            $highestName = (string) ($this->db()->fetchOne('SELECT name FROM suppliers WHERE id = ?', [$highestId]) ?: '');
        }

        $lastPayment = null;

        if ($this->ledgerReady()) {
            $row = $this->db()->fetchAssociative(
                "SELECT sl.amount, sl.created_datetime, s.name AS supplier_name
                   FROM supplier_ledger sl
              LEFT JOIN suppliers s ON s.id = sl.supplier_id
                  WHERE sl.entry_type = 'credit'
               ORDER BY sl.id DESC
                  LIMIT 1"
            );

            $lastPayment = $row === false ? null : $row;
        }

        return [
            'payable' => round($payable, 2),
            'advances' => round($advances, 2),
            'advanced_suppliers' => $advanceCount,
            'owing_suppliers' => $owingCount,
            'suppliers_total' => (int) ($counts['total'] ?? 0),
            'suppliers_active' => (int) ($counts['active'] ?? 0),
            'suppliers_inactive' => (int) ($counts['inactive'] ?? 0),
            'highest_amount' => round($highest, 2),
            'highest_name' => $highestName,
            'last_payment' => $lastPayment,
        ];
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $this->db()->insert('suppliers', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('suppliers', $data, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db()->delete('suppliers', ['id' => $id]);
    }

    /**
     * Why this supplier must NOT simply disappear — or null when it is safe.
     *
     * The legacy delete removed the row with no question asked. A supplier with a
     * ledger balance or with purchase orders behind them is not just a name: the
     * money and the documents point at that id, so removing it orphans both.
     */
    public function deleteBlockedReason(int $id): ?string
    {
        $orders = (int) $this->db()->fetchOne('SELECT COUNT(*) FROM purchase_order WHERE supplier_id = ?', [$id]);

        if ($orders > 0) {
            return sprintf('This supplier has %d purchase order(s). Deactivate them instead of deleting.', $orders);
        }

        if (!$this->ledgerReady()) {
            return null;
        }

        $balance = $this->balances()[$id] ?? 0.0;

        if (round($balance, 2) !== 0.0) {
            return $balance > 0
                ? 'This supplier is still owed money. Settle the account before deleting.'
                : 'This supplier has been paid ahead. Refund or adjust the account before deleting.';
        }

        $rows = (int) $this->db()->fetchOne('SELECT COUNT(*) FROM supplier_ledger WHERE supplier_id = ?', [$id]);

        return $rows > 0
            ? 'This supplier has ledger history. Deactivate them instead of deleting.'
            : null;
    }
}
