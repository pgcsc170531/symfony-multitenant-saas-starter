<?php

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Storefront deposits — a customer paying towards their credit balance.
 *
 * A request is only a request: nothing is credited until the shop confirms it,
 * and the confirmation goes through `LedgerRepository::post()` (the same funnel
 * the till uses, carry captured first). That keeps one source of truth for what
 * a customer owes.
 */
final class ShopDepositRepository
{
    public const METHODS = ['bank_transfer', 'cash'];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly LedgerRepository $ledger,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    public function tableReady(): bool
    {
        try {
            $this->db()->fetchOne('SELECT 1 FROM shop_deposits LIMIT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Queue a payment the customer says they have made (or is about to). */
    public function create(int $customerId, float $amount, string $method, ?string $note): int
    {
        $this->db()->insert('shop_deposits', [
            'customer_id' => $customerId,
            'amount' => number_format($amount, 2, '.', ''),
            'method' => \in_array($method, self::METHODS, true) ? $method : 'bank_transfer',
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 255) : null,
            'status' => 'pending',
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function forCustomer(int $customerId, int $limit = 10): array
    {
        if (!$this->tableReady()) {
            return [];
        }

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_deposits WHERE customer_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
                [$customerId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function pendingCount(int $customerId): int
    {
        if (!$this->tableReady()) {
            return 0;
        }

        try {
            return (int) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM shop_deposits WHERE customer_id = ? AND status = 'pending'",
                [$customerId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 60): array
    {
        if (!$this->tableReady()) {
            return [];
        }

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT d.*, c.fullname, c.mobile
                 FROM shop_deposits d
                 LEFT JOIN customers c ON c.id = d.customer_id
                 ORDER BY (d.status = \'pending\') DESC, d.id DESC
                 LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        if (!$this->tableReady()) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM shop_deposits WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** Recent ledger movements for one customer — the storefront's own history. */
    public function ledgerEntries(int $customerId, int $limit = 10): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, entry_type, amount, payment_method_name, reference_id, note, created_datetime
                 FROM customer_ledger
                 WHERE customer_id = ? AND deleted_at IS NULL
                 ORDER BY id DESC LIMIT ' . max(1, $limit),
                [$customerId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The shop confirms the money arrived: credit the customer through the ledger
     * funnel, remember the ledger row and the receipt number.
     *
     * @return array{ledger_id:int, reference:string}|null
     */
    public function confirm(int $depositId, int $userId, string $methodName): ?array
    {
        $deposit = $this->find($depositId);

        if ($deposit === null || (string) $deposit['status'] !== 'pending') {
            return null;
        }

        $customerId = (int) $deposit['customer_id'];
        $amount = round((float) $deposit['amount'], 2);

        try {
            $ledgerId = $this->ledger->post([
                'customer_id' => $customerId,
                'entry_type' => 'credit',
                'amount' => $amount,
                'payment_method_id' => null,
                'payment_method_name' => mb_substr($methodName, 0, 100),
                'reference_id' => null,
                'note' => $deposit['note'] !== null && $deposit['note'] !== ''
                    ? mb_substr((string) $deposit['note'], 0, 255)
                    : 'Deposit from the online store',
                'created_user_id' => $userId > 0 ? $userId : null,
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return null;
        }

        // The receipt number is derived from the row, exactly as the till does.
        $reference = 'RCP' . str_pad((string) $ledgerId, 6, '0', STR_PAD_LEFT);

        try {
            $this->ledger->updatePayment($ledgerId, ['reference_id' => $reference]);
        } catch (\Throwable) {
            // A reference is a nicety; the money is already recorded.
        }

        $this->db()->update('shop_deposits', [
            'status' => 'approved',
            'ledger_id' => $ledgerId,
            'reviewed_user_id' => $userId > 0 ? $userId : null,
            'reviewed_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $depositId]);

        return ['ledger_id' => $ledgerId, 'reference' => $reference];
    }

    public function reject(int $depositId, int $userId): bool
    {
        $deposit = $this->find($depositId);

        if ($deposit === null || (string) $deposit['status'] !== 'pending') {
            return false;
        }

        $this->db()->update('shop_deposits', [
            'status' => 'rejected',
            'reviewed_user_id' => $userId > 0 ? $userId : null,
            'reviewed_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $depositId]);

        return true;
    }
}
