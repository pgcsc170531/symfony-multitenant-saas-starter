<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: platform invoices and their ledger.
 *
 * Port of `application/models/landlord/Invoice_model.php` (plus the `invoices`
 * and `invoice_payments` reads `BillingInvoice` needed). Registry only.
 *
 * Two rules copied verbatim, because they are what make an invoice a document
 * and not a spreadsheet cell:
 *
 *   • the number is derived from the row id (`INV-YYYY-NNNNN`), so it is gapless
 *     and never collides — the row is inserted under a temporary unique value
 *     and renamed in the same request;
 *   • an issued invoice is never edited. A mistake is voided (the number stays
 *     used) or credited with a numbered credit note; the amounts already sent
 *     stay reproducible.
 *
 * The ledger is `invoice_payments`: `amount_paid` and the status are DERIVED
 * from it, never typed in.
 */
final class LandlordInvoiceRepository
{
    /** The statuses an invoice can carry (in menu order). */
    public const STATUSES = ['draft', 'issued', 'paid', 'void'];

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function search(string $q = '', string $status = '', int $tenantId = 0): array
    {
        $sql = 'SELECT i.*, t.name AS tenant_name, t.tenant_key,'
            . ' (SELECT COUNT(*) FROM invoice_lines l WHERE l.invoice_id = i.id AND l.tenant_id IS NOT NULL) AS group_lines'
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . ' WHERE 1 = 1';

        $params = [];

        if ($q !== '') {
            $sql .= ' AND (i.invoice_no LIKE ? OR t.name LIKE ? OR t.tenant_key LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }

        if ($status !== '') {
            $sql .= ' AND i.status = ?';
            $params[] = $status;
        }

        if ($tenantId > 0) {
            $sql .= ' AND i.tenant_id = ?';
            $params[] = $tenantId;
        }

        return $this->db()->fetchAllAssociative($sql . ' ORDER BY i.issued_date DESC, i.id DESC', $params);
    }

    /**
     * The open thing on a business — the newest draft or issued invoice. Used
     * by the console's group band ("next group invoice") and by nothing else.
     *
     * @return array<string,mixed>|null
     */
    public function openOrDraftFor(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM invoices WHERE tenant_id = ? AND status IN ('draft','issued') ORDER BY id DESC LIMIT 1",
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT i.*, t.name AS tenant_name, t.tenant_key, t.db_name'
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . ' WHERE i.id = ? LIMIT 1',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /**
     * The same row, locked for the length of a transaction: the once-and-only-
     * once check in `PlatformBilling::settle()` reads the status through here so
     * two operators pressing "Mark paid" at the same moment cannot both pass.
     *
     * @return array<string,mixed>|null
     */
    public function lockForUpdate(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * Create an invoice row. The number is `TMP-…` for the length of this call
     * and becomes `INV-YYYY-NNNNN` immediately after the id is known.
     *
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $subtotal = number_format((float) $data['subtotal'], 2, '.', '');
        $vat = number_format((float) ($data['vat'] ?? 0), 2, '.', '');
        $total = isset($data['total'])
            ? number_format((float) $data['total'], 2, '.', '')
            : number_format((float) $data['subtotal'] + (float) ($data['vat'] ?? 0), 2, '.', '');

        $this->db()->insert('invoices', [
            'tenant_id' => (int) $data['tenant_id'],
            // 07 — who pays. NULL = the business itself (today's rule); a group
            // invoice names the head office and carries each branch per line.
            'payer_tenant_id' => empty($data['payer_tenant_id']) ? null : (int) $data['payer_tenant_id'],
            'subscription_id' => empty($data['subscription_id']) ? null : (int) $data['subscription_id'],
            'invoice_no' => 'TMP-' . str_replace('.', '', uniqid('', true)),
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => $total,
            'currency' => empty($data['currency']) ? 'NGN' : (string) $data['currency'],
            'issued_date' => (string) $data['issued_date'],
            'due_date' => (string) $data['due_date'],
            'period_start' => empty($data['period_start']) ? null : (string) $data['period_start'],
            'period_end' => empty($data['period_end']) ? null : (string) $data['period_end'],
            // A proposal is written as `draft` and only becomes a document when
            // an operator issues it: until then the business cannot see it and
            // cannot pay it.
            'status' => \in_array((string) ($data['status'] ?? 'issued'), self::STATUSES, true)
                ? (string) ($data['status'] ?? 'issued')
                : 'issued',
            'payment_method' => 'bank_transfer',
            'note' => (string) ($data['note'] ?? ''),
            'created_user_id' => (int) ($data['created_user_id'] ?? 0),
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $this->db()->lastInsertId();

        $this->db()->update('invoices', [
            'invoice_no' => 'INV-' . date('Y') . '-' . str_pad((string) $id, 5, '0', \STR_PAD_LEFT),
        ], ['id' => $id]);

        return $id;
    }

    /**
     * Add the items a document is made of (`BillingInvoice::create()` calls
     * this after `create()`).
     *
     * @param array<int,array<string,mixed>> $lines description, quantity, unit_price, amount
     */
    public function addLines(int $invoiceId, array $lines): void
    {
        $position = 0;

        foreach ($lines as $line) {
            $this->db()->insert('invoice_lines', [
                'invoice_id' => $invoiceId,
                // 07 — which branch a line buys a period for. NULL on every
                // invoice that is not a group invoice.
                'tenant_id' => empty($line['tenant_id']) ? null : (int) $line['tenant_id'],
                'description' => (string) $line['description'],
                'quantity' => number_format((float) $line['quantity'], 2, '.', ''),
                'unit_price' => number_format((float) $line['unit_price'], 2, '.', ''),
                'amount' => number_format((float) $line['amount'], 2, '.', ''),
                'position' => $position++,
            ]);
        }
    }

    /**
     * Who an invoice pays for: the business it was raised on, plus every branch
     * named on one of its lines (07 §6).
     *
     * @return list<int> tenant ids, the owner first
     */
    public function subscriberTenants(int $invoiceId): array
    {
        $rows = $this->db()->fetchFirstColumn(
            'SELECT DISTINCT tenant_id FROM invoice_lines WHERE invoice_id = ? AND tenant_id IS NOT NULL ORDER BY tenant_id ASC',
            [$invoiceId]
        );

        return array_map('intval', $rows);
    }

    /**
     * @param array<string,mixed> $values tax_rate, credit_applied, public_token, verification_code, bank_details
     */
    public function stampDocument(int $invoiceId, array $values): void
    {
        $this->db()->update('invoices', $values, ['id' => $invoiceId]);
    }

    /** @return array<int,array<string,mixed>> */
    public function lines(int $invoiceId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY position ASC, id ASC',
            [$invoiceId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function payments(int $invoiceId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY id ASC',
            [$invoiceId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function creditNotes(int $invoiceId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM credit_notes WHERE invoice_id = ? ORDER BY id ASC',
            [$invoiceId]
        );
    }

    /**
     * The ledger movement with this reference, if it is already recorded — the
     * idempotency key for a repeated settlement.
     *
     * @return array<string,mixed>|null
     */
    public function findMovement(int $invoiceId, string $kind, string $reference): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT * FROM invoice_payments WHERE invoice_id = ? AND kind = ? AND reference = ? LIMIT 1',
            [$invoiceId, $kind, $reference]
        );

        return $row === false ? null : $row;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function addMovement(array $data): int
    {
        $this->db()->insert('invoice_payments', [
            'invoice_id' => (int) $data['invoice_id'],
            'tenant_id' => (int) $data['tenant_id'],
            'kind' => (string) $data['kind'],
            'amount' => number_format((float) $data['amount'], 2, '.', ''),
            'method' => substr((string) $data['method'], 0, 40),
            'reference' => ($data['reference'] ?? '') === '' ? null : (string) $data['reference'],
            'note' => ($data['note'] ?? '') === '' ? null : substr((string) $data['note'], 0, 255),
            'recorded_by' => substr((string) $data['recorded_by'], 0, 190),
            'claim_id' => empty($data['claim_id']) ? null : (int) $data['claim_id'],
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** What the ledger says has been paid: payments minus refunds. */
    public function paidToDate(int $invoiceId): float
    {
        $paid = $this->db()->fetchOne(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE -amount END), 0)"
            . ' FROM invoice_payments WHERE invoice_id = ?',
            [$invoiceId]
        );

        return round((float) $paid, 2);
    }

    /**
     * Write the derived state back: `amount_paid` and the status the ledger
     * implies. A void invoice stays void.
     */
    public function applyLedgerState(int $invoiceId, float $paid, string $status, ?string $paidDate): void
    {
        $this->db()->update('invoices', [
            'amount_paid' => number_format($paid, 2, '.', ''),
            'status' => $status,
            'paid_date' => $status === 'paid' ? $paidDate : null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $invoiceId]);
    }

    /**
     * `CN-YYYY-NNNNN`, allocated from the table so a deleted note never reuses a
     * number a customer may still hold.
     */
    public function nextCreditNoteNo(): string
    {
        $last = (int) $this->db()->fetchOne('SELECT COALESCE(MAX(id), 0) FROM credit_notes');

        return 'CN-' . date('Y') . '-' . str_pad((string) ($last + 1), 5, '0', \STR_PAD_LEFT);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function addCreditNote(array $data): void
    {
        $this->db()->insert('credit_notes', [
            'tenant_id' => (int) $data['tenant_id'],
            'invoice_id' => (int) $data['invoice_id'],
            'note_no' => (string) $data['note_no'],
            'amount' => number_format((float) $data['amount'], 2, '.', ''),
            'currency' => (string) $data['currency'],
            'reason' => substr((string) $data['reason'], 0, 255),
            'created_user_id' => (int) $data['created_user_id'],
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteCreditNote(string $noteNo): void
    {
        $this->db()->delete('credit_notes', ['note_no' => $noteNo]);
    }

    /** @return array<string,mixed>|null the tenant's open invoice, if any */
    public function openForTenant(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM invoices WHERE tenant_id = ? AND status = 'issued' ORDER BY id DESC LIMIT 1",
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The proposals waiting for an operator's go-ahead, newest period first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function drafts(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT i.*, t.name AS tenant_name, t.tenant_key, t.status AS tenant_status"
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . " WHERE i.status = 'draft' ORDER BY i.due_date ASC, i.id ASC"
        );
    }

    /**
     * Does this business already have something on its desk — an issued invoice
     * or a proposal? A second one is never raised on top of an unanswered one.
     */
    public function hasOpenOrDraft(int $tenantId): bool
    {
        return (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM invoices WHERE tenant_id = ? AND status IN ('issued','draft')",
            [$tenantId]
        ) > 0;
    }

    /** A proposal becomes a document: the business can see it and pay it. */
    public function issueDraft(int $id, string $issuedDate, string $note = ''): void
    {
        $fields = [
            'status' => 'issued',
            'issued_date' => $issuedDate,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ];

        if ($note !== '') {
            $fields['note'] = $note;
        }

        $this->db()->update('invoices', $fields, ['id' => $id]);
    }

    /**
     * True when this agreement period has already been invoiced (paid or
     * unpaid). A void invoice does not count, so it can be re-issued.
     */
    public function isBilled(int $subscriptionId): bool
    {
        return (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM invoices WHERE subscription_id = ? AND status IN ('issued','paid')",
            [$subscriptionId]
        ) > 0;
    }

    /** Attach an invoice to the agreement whose period it pays for. */
    public function linkSubscription(int $invoiceId, int $subscriptionId): void
    {
        $this->db()->update('invoices', [
            'subscription_id' => $subscriptionId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $invoiceId]);
    }

    /** What the gateway charged to take the payment (informational). */
    public function recordGatewayFee(int $invoiceId, float $fee): void
    {
        $this->db()->update('invoices', [
            'gateway_fee' => number_format(round($fee, 2), 2, '.', ''),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $invoiceId]);
    }

    /**
     * @return array{unpaid_count:int,unpaid_amount:float,paid_month:float}
     */
    public function totals(): array
    {
        $unpaid = $this->db()->fetchAssociative(
            "SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount FROM invoices WHERE status = 'issued'"
        );

        $paid = $this->db()->fetchOne(
            "SELECT COALESCE(SUM(total), 0) FROM invoices WHERE status = 'paid' AND paid_date >= ?",
            [date('Y-m-01')]
        );

        return [
            'unpaid_count' => (int) ($unpaid['total'] ?? 0),
            'unpaid_amount' => (float) ($unpaid['amount'] ?? 0.0),
            'paid_month' => (float) $paid,
        ];
    }

    /**
     * Run a cross-row write (invoice + ledger + subscription + tenant status) in
     * one transaction, so a settlement cannot stop half-way.
     *
     * @template T
     * @param  callable():T $work
     * @return T
     */
    public function transactional(callable $work): mixed
    {
        return $this->db()->transactional($work);
    }
}
