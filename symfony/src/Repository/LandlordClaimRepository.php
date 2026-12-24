<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: payment claims.
 *
 * A "claim" is the shop telling us it has paid (a bank transfer, usually with a
 * slip attached). Port of the query side of
 * `application/controllers/landlord/Claims.php`.
 *
 * The edus rule it keeps: the customer may TELL us they paid, but money is only
 * recorded when an operator confirms it against the bank. Approving calls the
 * same settlement path as every other payment, so the invoice, the period and
 * the shop's status move together.
 */
final class LandlordClaimRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * What is waiting for a human, oldest first (a queue is fair when it is
     * first-in-first-out).
     *
     * @return array<int,array<string,mixed>>
     */
    public function pending(): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT c.*, t.name AS tenant_name, t.tenant_key, i.invoice_no, i.total, i.amount_paid'
            . ' FROM billing_claims c'
            . ' JOIN tenants t ON t.id = c.tenant_id'
            . ' JOIN invoices i ON i.id = c.invoice_id'
            . " WHERE c.status = 'pending' ORDER BY c.id ASC"
        );
    }

    /**
     * What has already been answered, newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 40): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT c.*, t.name AS tenant_name, t.tenant_key, i.invoice_no'
            . ' FROM billing_claims c'
            . ' JOIN tenants t ON t.id = c.tenant_id'
            . ' JOIN invoices i ON i.id = c.invoice_id'
            . " WHERE c.status <> 'pending' ORDER BY c.id DESC LIMIT " . max(1, $limit)
        );
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM billing_claims WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** Record the operator's answer: approved / declined, with the note the shop sees. */
    public function review(int $id, string $status, string $by, string $note): void
    {
        $this->db()->update('billing_claims', [
            'status' => $status,
            'reviewed_by' => substr($by, 0, 190),
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_note' => $note === '' ? null : substr($note, 0, 255),
        ], ['id' => $id]);
    }

    /**
     * The claim a shop just submitted (the desk's side of the same table).
     *
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $this->db()->insert('billing_claims', [
            'tenant_id' => (int) $data['tenant_id'],
            'invoice_id' => (int) $data['invoice_id'],
            'amount' => number_format((float) $data['amount'], 2, '.', ''),
            'method' => (string) $data['method'],
            'reference' => substr((string) $data['reference'], 0, 120),
            'proof_path' => ($data['proof_path'] ?? '') === '' ? null : (string) $data['proof_path'],
            'note' => ($data['note'] ?? '') === '' ? null : substr((string) $data['note'], 0, 255),
            'status' => 'pending',
            'reviewed_by' => '',
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** Is a claim already waiting for this invoice? */
    public function pendingForInvoice(int $invoiceId): bool
    {
        return (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM billing_claims WHERE invoice_id = ? AND status = 'pending'",
            [$invoiceId]
        ) > 0;
    }

    /**
     * This business's claims, newest first (what the desk shows it).
     *
     * @return array<int,array<string,mixed>>
     */
    public function forTenant(int $tenantId, int $limit = 20): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT c.*, i.invoice_no FROM billing_claims c'
            . ' LEFT JOIN invoices i ON i.id = c.invoice_id'
            . ' WHERE c.tenant_id = ? ORDER BY c.id DESC LIMIT ' . max(1, $limit),
            [$tenantId]
        );
    }
}
