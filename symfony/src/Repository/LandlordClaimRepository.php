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
}
