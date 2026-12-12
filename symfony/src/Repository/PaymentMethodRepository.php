<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F1.4 — payment methods: data access.
 *
 * Port of `Setting_model::fetch_payment_data()` / `record_payment_count()` (both
 * ordered `id DESC`) and the writes in `Setting::insertPaymentMethod/updatePaymentMethod/
 * deletePaymentMethod`.
 *
 * The legacy delete removed the row unconditionally. This port first counts the
 * places the method is already written into — a sale, a payment, a customer or
 * supplier ledger row, an outlet payment, an online order — because those rows
 * keep the method's NAME as well as its id, and a deleted method leaves the
 * settings screen unable to explain them. `usage()` is that count.
 */
final class PaymentMethodRepository
{
    /** column that holds a method id, per table (checked only if the table exists) */
    private const REFERENCES = [
        'orders' => 'payment_method',
        'order_payments' => 'payment_method_id',
        'order_payment_outlet' => 'payment_method_id',
        'customer_ledger' => 'payment_method_id',
        'supplier_ledger' => 'payment_method_id',
        'shop_order_payments' => 'payment_method_id',
    ];

    /** @var array<int,string>|null tables that exist in this tenant, once per request */
    private ?array $tables = null;

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,array<string,mixed>> newest first, as the legacy listed them */
    public function page(int $limit, int $offset): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT id, name, status FROM payment_method ORDER BY id DESC LIMIT '
            . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    public function count(): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM payment_method');
    }

    /**
     * Every method, oldest first — the order the legacy `getDataAll('payment_method',
     * 'id', 'ASC')` produced for the Receive Payment picker. Inactive methods are
     * included on purpose: a shop may still be taking a deposit into a method it has
     * since retired, and the receipt has to be able to name it.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT id, name, status FROM payment_method ORDER BY id ASC'
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id, name, status FROM payment_method WHERE id = ?',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /**
     * The legacy allowed two methods with the same name; this port refuses the
     * second one, because the POS and the receipts show the name and nothing
     * else — two "Cash" rows are indistinguishable to the person using them.
     */
    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM payment_method WHERE LOWER(name) = LOWER(?)';
        $params = [$name];

        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (bool) $this->db()->fetchOne($sql . ' LIMIT 1', $params);
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $this->db()->insert('payment_method', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('payment_method', $data, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db()->delete('payment_method', ['id' => $id]);
    }

    /**
     * How many rows already point at this method, table by table.
     *
     * @return array<string,int> table => rows, only tables that exist
     */
    public function usage(int $id): array
    {
        $existing = $this->existingTables();
        $usage = [];

        foreach (self::REFERENCES as $table => $column) {
            if (!\in_array($table, $existing, true)) {
                continue;
            }

            try {
                $count = (int) $this->db()->fetchOne(
                    'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = ?',
                    [$id]
                );
            } catch (\Throwable) {
                continue;   // a tenant whose table predates that column
            }

            if ($count > 0) {
                $usage[$table] = $count;
            }
        }

        return $usage;
    }

    public function usageTotal(int $id): int
    {
        return array_sum($this->usage($id));
    }

    /** @return array<int,string> */
    private function existingTables(): array
    {
        if ($this->tables !== null) {
            return $this->tables;
        }

        try {
            $all = $this->db()->createSchemaManager()->listTableNames();
        } catch (\Throwable) {
            return $this->tables = [];
        }

        return $this->tables = array_map('strtolower', $all);
    }
}
