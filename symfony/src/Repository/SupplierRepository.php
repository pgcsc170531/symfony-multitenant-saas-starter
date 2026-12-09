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
    /* ----------------------------------------------------------------- ledger */

    /**
     * One supplier's statement, oldest first — the order the shop reads it in, and
     * the only order in which a running balance makes sense.
     *
     * @return list<array<string,mixed>>
     */
    public function entries(int $supplierId): array
    {
        if (!$this->ledgerReady()) {
            return [];
        }

        return $this->db()->fetchAllAssociative(
            'SELECT l.*, u.fullname AS created_by_name
               FROM supplier_ledger l
          LEFT JOIN users u ON u.id = l.created_user_id
              WHERE l.supplier_id = ?
           ORDER BY l.id ASC',
            [$supplierId]
        );
    }

    /**
     * The date to SHOW for a ledger row: the business date the money moved when it
     * was recorded (db_upgrade_036), otherwise the day the row was written.
     *
     * @param array<string,mixed> $row
     */
    public function rowDate(array $row): string
    {
        $paid = (string) ($row['payment_date'] ?? '');

        if ($paid !== '' && $paid !== '0000-00-00') {
            return $paid;
        }

        return (string) ($row['created_datetime'] ?? '');
    }

    /**
     * Does this installation store the payment's business date yet?
     */
    public function paymentDateReady(): bool
    {
        try {
            $this->db()->fetchOne('SELECT payment_date FROM supplier_ledger LIMIT 1');
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /** What we still owe ONE supplier (negative = we overpaid them). */
    public function balance(int $supplierId): float
    {
        if (!$this->ledgerReady()) {
            return 0.0;
        }

        $value = $this->db()->fetchOne(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END), 0)
               FROM supplier_ledger WHERE supplier_id = ?",
            [$supplierId]
        );

        return round((float) $value, 2);
    }

    /** @return list<array<string,mixed>> the payment methods a payment may name */
    public function paymentMethods(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name FROM payment_method WHERE status = '1' ORDER BY name ASC"
        );
    }

    /**
     * THE funnel for every supplier ledger write: the row goes in, then the balance
     * it produced is FROZEN onto it, so an old statement never changes because
     * something happened later.
     *
     * @param array<string,mixed> $data
     *
     * @return int the new supplier_ledger.id, or 0 when it could not be written
     */
    public function postEntry(array $data): int
    {
        if (!$this->ledgerReady()) {
            return 0;
        }

        $supplierId = (int) ($data['supplier_id'] ?? 0);

        if ($supplierId <= 0) {
            return 0;
        }

        if (!isset($data['entry_type']) || !\in_array($data['entry_type'], ['debit', 'credit'], true)) {
            $data['entry_type'] = 'debit';
        }

        if (empty($data['created_datetime'])) {
            $data['created_datetime'] = date('Y-m-d H:i:s');
        }

        // Not every installation has run db_upgrade_036 yet; drop the answer when
        // the column is not there rather than failing the insert.
        if (!empty($data['payment_date']) && !$this->paymentDateReady()) {
            unset($data['payment_date']);
        }

        $db = $this->db();
        $db->insert('supplier_ledger', $data);
        $id = (int) $db->lastInsertId();

        if ($id > 0) {
            $db->update('supplier_ledger', ['balance_after' => $this->balance($supplierId)], ['id' => $id]);
        }

        return $id;
    }

    /**
     * The receipt payload for a supplier payment — the exact shape the ledger screen
     * and the printed slip consume, built from the ledger row itself so a payment
     * taken at receive time and one taken here print identical slips.
     *
     * @return array<string,mixed>|null
     */
    public function paymentReceipt(int $ledgerId): ?array
    {
        $row = $this->entry($ledgerId);

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'reference' => (string) $row['reference_id'],
            'supplier_id' => (int) $row['supplier_id'],
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'amount_paid' => round((float) $row['amount'], 2),
            'balance' => round((float) $row['balance_after'], 2),
            'payment_method' => (string) $row['payment_method_name'],
            'received_by' => (string) ($row['created_by_name'] ?? ''),
            'payment_date' => substr($this->rowDate($row), 0, 10),
            'datetime' => (string) $row['created_datetime'],
            'receipt_url' => '/setting/print_supplier_receipt?id=' . (int) $row['id'],
        ];
    }

    /**
     * One ledger row with its supplier and the person who recorded it.
     *
     * @return array<string,mixed>|null
     */
    public function entry(int $ledgerId): ?array
    {
        if (!$this->ledgerReady()) {
            return null;
        }

        $row = $this->db()->fetchAssociative(
            'SELECT l.*, s.name AS supplier_name, u.fullname AS created_by_name
               FROM supplier_ledger l
          LEFT JOIN suppliers s ON s.id = l.supplier_id
          LEFT JOIN users u ON u.id = l.created_user_id
              WHERE l.id = ?
              LIMIT 1',
            [$ledgerId]
        );

        return $row === false ? null : $row;
    }

    /** Give a payment its receipt number (`SPY000123`) once the row exists. */
    public function updateLedgerReference(int $ledgerId, string $reference): void
    {
        if ($ledgerId <= 0 || !$this->ledgerReady()) {
            return;
        }

        $this->db()->update('supplier_ledger', ['reference_id' => $reference], ['id' => $ledgerId]);
    }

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
