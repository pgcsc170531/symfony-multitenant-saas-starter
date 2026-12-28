<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\LandlordInvoiceRepository;

/**
 * F7.2 — the invoice document and its ledger.
 *
 * Port of `application/libraries/Tenancy/BillingInvoice.php`, reduced to what
 * the console needs (the PDF renderer and the shop-side document come with
 * F7.5). What is ported is the part that makes an invoice a document:
 *
 *   • it is itemised, and the LINES are what the total is derived from;
 *   • VAT and the due date come from the platform's billing settings, never
 *     from a typed-in number;
 *   • money is recorded in `invoice_payments` and `amount_paid` / `status` are
 *     RE-DERIVED from that ledger — which is why the same reference cannot be
 *     applied twice and why a fully credited invoice counts as paid;
 *   • an issued invoice is never edited: a mistake is a numbered credit note.
 */
final class BillingInvoice
{
    public function __construct(
        private readonly LandlordInvoiceRepository $invoices,
        private readonly BillingSettings $settings,
    ) {
    }

    /**
     * Raise an invoice with itemised lines.
     *
     * @param  array<string,mixed>             $data  tenant_id, subscription_id, currency, issued_date, due_date, period_start, period_end, note, created_user_id
     * @param  array<int,array<string,mixed>>  $lines description, quantity, unit_price
     * @return array{ok:bool,message:string,id:int,invoice:?array<string,mixed>}
     */
    public function create(array $data, array $lines): array
    {
        $clean = [];

        foreach ($lines as $line) {
            $description = trim((string) ($line['description'] ?? ''));

            if ($description === '') {
                continue;
            }

            $quantity = round((float) ($line['quantity'] ?? 1), 2);
            $unitPrice = round((float) ($line['unit_price'] ?? 0), 2);

            $clean[] = [
                // 07 — the branch this line buys a period for (group invoice).
                'tenant_id' => empty($line['tenant_id']) ? null : (int) $line['tenant_id'],
                'description' => substr($description, 0, 190),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => round($quantity * $unitPrice, 2),
            ];
        }

        if ($clean === []) {
            return ['ok' => false, 'message' => 'An invoice needs at least one line.', 'id' => 0, 'invoice' => null];
        }

        $subtotal = 0.0;
        $credit = 0.0;

        foreach ($clean as $line) {
            $subtotal += $line['amount'];

            if ($line['amount'] < 0) {
                $credit += abs($line['amount']);
            }
        }

        $subtotal = round($subtotal, 2);
        $taxRate = $this->settings->decimal('vat_rate');
        $vat = $subtotal > 0 ? round($subtotal * ($taxRate / 100), 2) : 0.0;
        $total = round($subtotal + $vat, 2);

        $dueDays = max(0, $this->settings->int('due_days'));

        $id = $this->invoices->create([
            'tenant_id' => (int) $data['tenant_id'],
            'payer_tenant_id' => empty($data['payer_tenant_id']) ? null : (int) $data['payer_tenant_id'],
            'subscription_id' => empty($data['subscription_id']) ? null : (int) $data['subscription_id'],
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => $total,
            'currency' => empty($data['currency']) ? $this->settings->get('currency', 'NGN') : $data['currency'],
            'issued_date' => empty($data['issued_date']) ? date('Y-m-d') : $data['issued_date'],
            'due_date' => empty($data['due_date'])
                ? date('Y-m-d', strtotime('+' . $dueDays . ' days'))
                : $data['due_date'],
            'period_start' => empty($data['period_start']) ? null : $data['period_start'],
            'period_end' => empty($data['period_end']) ? null : $data['period_end'],
            // A proposal is a `draft`: computed, not yet sent. Everything else
            // is an issued document from the moment it exists.
            'status' => (string) ($data['status'] ?? 'issued'),
            'note' => (string) ($data['note'] ?? ''),
            'created_user_id' => (int) ($data['created_user_id'] ?? 0),
        ]);

        $this->invoices->addLines($id, $clean);

        $this->invoices->stampDocument($id, [
            'tax_rate' => number_format($taxRate, 2, '.', ''),
            'credit_applied' => number_format($credit, 2, '.', ''),
            'public_token' => bin2hex(random_bytes(12)),
            'verification_code' => $this->newCode(),
            'bank_details' => implode("\n", $this->settings->bankLines()),
        ]);

        return ['ok' => true, 'message' => 'Invoice created.', 'id' => $id, 'invoice' => $this->invoices->get($id)];
    }

    /**
     * The code printed on an invoice document, allocated once per invoice so a
     * reprint keeps the copy already in the customer's file (CI3 `verify_code()`).
     *
     * @param array<string,mixed> $invoice the registry row
     */
    public function verificationCode(array $invoice): string
    {
        $existing = trim((string) ($invoice['verification_code'] ?? ''));

        if ($existing !== '') {
            return $existing;
        }

        $code = $this->newCode();
        $this->invoices->stampDocument((int) $invoice['id'], ['verification_code' => $code]);

        return $code;
    }

    /**
     * Record money against an invoice and re-derive its state from the ledger.
     *
     * @return array{ok:bool,message:string,status:?string,outstanding:float,payment_id:int,duplicate:bool}
     */
    public function recordPayment(
        int $invoiceId,
        float $amount,
        string $method,
        string $reference,
        string $note,
        string $recordedBy,
        ?int $claimId = null
    ): array {
        return $this->move($invoiceId, 'payment', $amount, $method, $reference, $note, $recordedBy, $claimId);
    }

    /**
     * Issue a NUMBERED credit note against an invoice.
     *
     * The only way to reduce what an issued invoice asks for: the document is
     * never edited, and the credit goes through the same ledger as a payment
     * (method `credit_note`, reference = the note number), so `amount_paid`
     * stays derivable from the ledger alone. The reference is unique, so the
     * same note cannot be applied twice.
     *
     * @return array{ok:bool,message:string,note_no:string,status:?string,outstanding:float}
     */
    public function issueCreditNote(int $invoiceId, float $amount, string $reason, int $recordedBy): array
    {
        $invoice = $this->invoices->get($invoiceId);

        if ($invoice === null) {
            return $this->fail('That invoice does not exist.');
        }

        if ((string) $invoice['status'] === 'void') {
            return $this->fail('A void invoice cannot take a credit note.');
        }

        $amount = round($amount, 2);

        if ($amount <= 0) {
            return $this->fail('The credit must be greater than zero.');
        }

        $outstanding = $this->outstanding($invoice);

        if ($amount > $outstanding + 0.005) {
            return $this->fail('The credit cannot exceed the ' . number_format($outstanding, 2) . ' still owed.');
        }

        $noteNo = $this->invoices->nextCreditNoteNo();

        $this->invoices->addCreditNote([
            'tenant_id' => (int) $invoice['tenant_id'],
            'invoice_id' => (int) $invoice['id'],
            'note_no' => $noteNo,
            'amount' => $amount,
            'currency' => empty($invoice['currency']) ? $this->settings->get('currency', 'NGN') : $invoice['currency'],
            'reason' => trim($reason),
            'created_user_id' => $recordedBy,
        ]);

        $movement = $this->recordPayment((int) $invoice['id'], $amount, 'credit_note', $noteNo, trim($reason), 'console');

        if (empty($movement['ok'])) {
            // The note row is only meaningful with its money movement.
            $this->invoices->deleteCreditNote($noteNo);

            return [
                'ok' => false,
                'message' => $movement['message'],
                'note_no' => '',
                'status' => $movement['status'],
                'outstanding' => $movement['outstanding'],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Credit note ' . $noteNo . ' issued.',
            'note_no' => $noteNo,
            'status' => $movement['status'],
            'outstanding' => $movement['outstanding'],
        ];
    }

    /**
     * Re-derive `amount_paid` and the status from the ledger.
     *
     * @return array{status:string,outstanding:float,paid:float}
     */
    public function recalculate(int $invoiceId): array
    {
        $invoice = $this->invoices->get($invoiceId);

        if ($invoice === null) {
            return ['status' => 'void', 'outstanding' => 0.0, 'paid' => 0.0];
        }

        $paid = $this->invoices->paidToDate($invoiceId);
        $total = round((float) $invoice['total'], 2);
        $outstanding = round(max(0, $total - $paid), 2);

        $status = (string) $invoice['status'];

        if ($status !== 'void') {
            $status = ($paid + 0.005 >= $total) ? 'paid' : 'issued';
        }

        $paidDate = $status === 'paid'
            ? (string) ($invoice['paid_date'] ?: date('Y-m-d'))
            : null;

        $this->invoices->applyLedgerState($invoiceId, $paid, $status, $paidDate);

        return ['status' => $status, 'outstanding' => $outstanding, 'paid' => $paid];
    }

    /** @param array<string,mixed> $invoice */
    public function outstanding(array $invoice): float
    {
        return round(max(0, (float) $invoice['total'] - (float) $invoice['amount_paid']), 2);
    }

    /**
     * @param  array<string,mixed> $invoice
     * @return array{ok:bool,message:string,status:?string,outstanding:float,payment_id:int,duplicate:bool}
     */
    private function move(
        int $invoiceId,
        string $kind,
        float $amount,
        string $method,
        string $reference,
        string $note,
        string $recordedBy,
        ?int $claimId
    ): array {
        $invoice = $this->invoices->get($invoiceId);

        if ($invoice === null) {
            return $this->fail('That invoice does not exist.');
        }

        if ((string) $invoice['status'] === 'void') {
            return $this->fail('A void invoice cannot take money.');
        }

        $amount = round($amount, 2);

        if ($amount <= 0) {
            return $this->fail('The amount must be greater than zero.');
        }

        $reference = substr(trim($reference), 0, 120);
        $kind = $kind === 'refund' ? 'refund' : 'payment';

        if ($reference !== '') {
            $existing = $this->invoices->findMovement($invoiceId, $kind, $reference);

            if ($existing !== null) {
                return [
                    'ok' => true,
                    'message' => 'That reference was already recorded.',
                    'status' => (string) $invoice['status'],
                    'outstanding' => $this->outstanding($invoice),
                    'payment_id' => (int) $existing['id'],
                    'duplicate' => true,
                ];
            }
        }

        $paymentId = $this->invoices->addMovement([
            'invoice_id' => $invoiceId,
            'tenant_id' => (int) $invoice['tenant_id'],
            'kind' => $kind,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'note' => $note,
            'recorded_by' => $recordedBy,
            'claim_id' => $claimId,
        ]);

        $state = $this->recalculate($invoiceId);

        return [
            'ok' => true,
            'message' => $kind === 'refund' ? 'Refund recorded.' : 'Payment recorded.',
            'status' => $state['status'],
            'outstanding' => $state['outstanding'],
            'payment_id' => $paymentId,
            'duplicate' => false,
        ];
    }

    /**
     * The code printed on the document so a payer (or an auditor) can check that
     * the invoice they hold is the one this platform issued.
     */
    private function newCode(): string
    {
        return strtoupper(substr(bin2hex(random_bytes(8)), 0, 12));
    }

    /**
     * One failure shape for both callers (the movement and the credit note read
     * different keys out of it).
     *
     * @return array{ok:bool,message:string,note_no:string,status:?string,outstanding:float,payment_id:int,duplicate:bool}
     */
    private function fail(string $message): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'note_no' => '',
            'status' => null,
            'outstanding' => 0.0,
            'payment_id' => 0,
            'duplicate' => false,
        ];
    }
}
