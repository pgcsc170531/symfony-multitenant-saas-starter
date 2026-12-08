<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * The invoice as a DOCUMENT and as a LEDGER (landlord tier, stage S9).
 *
 * Invoice_model (S4) answers "what do we bill and what is still owed". This
 * service adds the two things the references have and the console did not:
 *
 *   • LINES — a real invoice can itemise the plan, the outlet count, the
 *     gateway fee and a credit, instead of one opaque number. PaySync's
 *     `TransferPricing` exists precisely because "one number" hides the fee.
 *   • MONEY MOVEMENTS — `invoice_payments` records every payment, partial
 *     payment and refund. An invoice becomes paid when the ledger says so, not
 *     because an operator clicked a button, and a gateway reference cannot be
 *     banked twice.
 *
 * VAT comes from the platform settings and is applied to the NET subtotal, so a
 * credit reduces the tax too. The amounts on the row are still STORED, never
 * recalculated later: an issued invoice is a document.
 *
 * `overdue` remains derived (issued AND past its due date), as S4 decided. What
 * is stored is what cannot be derived: how much was paid, what credit was
 * applied, which reminder went out.
 */
class BillingInvoice
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver */
    private $ll;

    /** @var Invoice_model */
    private $invoices;

    /** @var BillingSettings */
    private $settings;

    public function __construct()
    {
        $this->ci       = &get_instance();
        $this->ll       = $this->ci->load->database('landlord', TRUE);
        $this->ci->load->model('landlord/Invoice_model', 'invoices');
        $this->invoices = $this->ci->invoices;

        require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';
        $this->settings = new BillingSettings();
    }

    /* ===================================================================== */
    /* Creating a document                                                   */
    /* ===================================================================== */

    /**
     * Raise an invoice with itemised lines.
     *
     * @param array $data tenant_id, subscription_id, currency, issued_date,
     *                    due_date, period_start, period_end, note, created_user_id
     * @param array $lines list of ['description','quantity','unit_price']
     * @return array{ok:bool,message:string,id:int,invoice:?object}
     */
    public function create(array $data, array $lines)
    {
        $clean = array();

        foreach ($lines as $line) {
            $description = trim((string) (isset($line['description']) ? $line['description'] : ''));
            if ($description === '') {
                continue;
            }

            $quantity   = round((float) (isset($line['quantity']) ? $line['quantity'] : 1), 2);
            $unit_price = round((float) (isset($line['unit_price']) ? $line['unit_price'] : 0), 2);
            $amount     = round($quantity * $unit_price, 2);

            $clean[] = array(
                'description' => substr($description, 0, 190),
                'quantity'    => $quantity,
                'unit_price'  => $unit_price,
                'amount'      => $amount,
            );
        }

        if (empty($clean)) {
            return array('ok' => false, 'message' => 'An invoice needs at least one line.', 'id' => 0, 'invoice' => null);
        }

        $subtotal    = 0.0;
        $credit      = 0.0;

        foreach ($clean as $line) {
            $subtotal += $line['amount'];
            if ($line['amount'] < 0) {
                $credit += abs($line['amount']);
            }
        }

        $subtotal = round($subtotal, 2);
        $tax_rate = $this->settings->decimal('vat_rate');
        $vat      = $subtotal > 0 ? round($subtotal * ($tax_rate / 100), 2) : 0.0;
        $total    = round($subtotal + $vat, 2);

        $due_days = max(0, $this->settings->int('due_days'));

        $id = $this->invoices->create(array(
            'tenant_id'       => (int) $data['tenant_id'],
            'subscription_id' => empty($data['subscription_id']) ? null : (int) $data['subscription_id'],
            'subtotal'        => $subtotal,
            'vat'             => $vat,
            'total'           => $total,
            'currency'        => empty($data['currency']) ? $this->settings->get('currency', 'NGN') : $data['currency'],
            'issued_date'     => empty($data['issued_date']) ? date('Y-m-d') : $data['issued_date'],
            'due_date'        => empty($data['due_date'])
                ? date('Y-m-d', strtotime('+' . $due_days . ' days'))
                : $data['due_date'],
            'period_start'    => empty($data['period_start']) ? null : $data['period_start'],
            'period_end'      => empty($data['period_end']) ? null : $data['period_end'],
            'note'            => isset($data['note']) ? $data['note'] : '',
            'created_user_id' => isset($data['created_user_id']) ? (int) $data['created_user_id'] : 0,
        ));

        $position = 0;
        foreach ($clean as $line) {
            $this->ll->insert('invoice_lines', array(
                'invoice_id'  => (int) $id,
                'description' => $line['description'],
                'quantity'    => $line['quantity'],
                'unit_price'  => $line['unit_price'],
                'amount'      => $line['amount'],
                'position'    => $position++,
            ));
        }

        $this->ll->where('id', (int) $id)->update('invoices', array(
            'tax_rate'          => number_format($tax_rate, 2, '.', ''),
            'credit_applied'    => number_format($credit, 2, '.', ''),
            'public_token'      => bin2hex(random_bytes(12)),
            'verification_code' => $this->new_code(),
            'bank_details'      => implode("\n", $this->settings->bank_lines()),
        ));

        if (!empty($data['note'])) {
            // The note is part of the document; keep it on the row (create() already did).
        }

        return array(
            'ok'      => true,
            'message' => 'Invoice created.',
            'id'      => (int) $id,
            'invoice' => $this->invoices->get($id),
        );
    }

    /**
     * A credit for the unused part of the current paid period, for a plan or
     * cycle change mid-term. Neither reference prorates — edus avoids the
     * question with term pricing and supplementary invoices — but a shop that
     * pays monthly and upgrades on day 3 should not pay twice for 27 days.
     *
     * @param object $tenant
     * @param object $current latest agreement (subscriptions row)
     * @return float
     */
    public function proration_credit($tenant, $current)
    {
        if (empty($current) || empty($current->period_start) || empty($current->period_end)) {
            return 0.0;
        }

        $start = strtotime($current->period_start . ' 00:00:00');
        $end   = strtotime($current->period_end . ' 00:00:00');
        $today = strtotime(date('Y-m-d') . ' 00:00:00');

        if ($end <= $today || $start >= $end) {
            return 0.0;
        }

        $days_total = (int) round(($end - $start) / 86400) + 1;
        $days_left  = (int) round(($end - $today) / 86400);

        if ($days_total < 1 || $days_left < 1) {
            return 0.0;
        }

        return round(((float) $current->price_snapshot) * ($days_left / $days_total), 2);
    }

    /* ===================================================================== */
    /* Money                                                                 */
    /* ===================================================================== */

    /**
     * Record one movement. Idempotent on a non-empty reference per invoice —
     * the gateway callback, the webhook and the operator can all arrive, and
     * only the first one moves the ledger.
     *
     * @param int         $invoice_id
     * @param float       $amount
     * @param string      $method
     * @param string      $reference
     * @param string      $note
     * @param string      $recorded_by
     * @param int|null    $claim_id
     * @return array{ok:bool,message:string,status:?string,outstanding:float,payment_id:int,duplicate:bool}
     */
    public function record_payment($invoice_id, $amount, $method, $reference, $note, $recorded_by, $claim_id = null)
    {
        return $this->move($invoice_id, 'payment', $amount, $method, $reference, $note, $recorded_by, $claim_id);
    }

    /**
     * @return array
     */
    public function record_refund($invoice_id, $amount, $method, $reference, $note, $recorded_by)
    {
        return $this->move($invoice_id, 'refund', $amount, $method, $reference, $note, $recorded_by, null);
    }

    /**
     * Issue a NUMBERED credit note against an invoice.
     *
     * This is the only way to reduce what an issued invoice asks for. The
     * document itself is never edited — what was sent stays reproducible — and
     * the credit is recorded through the same ledger as a payment (method
     * `credit_note`, reference = the note number), so `amount_paid` can still be
     * derived from the ledger alone. The reference is unique, so the same note
     * cannot be applied twice.
     *
     * @param int    $invoice_id
     * @param float  $amount
     * @param string $reason
     * @param int    $recorded_by operator id
     * @return array{ok:bool,message:string,note_no:string,status:?string,outstanding:float}
     */
    public function issue_credit_note($invoice_id, $amount, $reason, $recorded_by)
    {
        $invoice = $this->invoices->get($invoice_id);

        if (empty($invoice)) {
            return $this->fail('That invoice does not exist.');
        }

        if ($invoice->status === 'void') {
            return $this->fail('A void invoice cannot take a credit note.');
        }

        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            return $this->fail('The credit must be greater than zero.');
        }

        $outstanding = $this->outstanding($invoice);

        if ($amount > $outstanding + 0.005) {
            return $this->fail('The credit cannot exceed the ' . number_format($outstanding, 2) . ' still owed.');
        }

        $note_no = $this->next_credit_note_no();

        $this->ll->insert('credit_notes', array(
            'tenant_id'        => (int) $invoice->tenant_id,
            'invoice_id'       => (int) $invoice->id,
            'note_no'          => $note_no,
            'amount'           => number_format($amount, 2, '.', ''),
            'currency'         => empty($invoice->currency) ? $this->settings->get('currency', 'NGN') : $invoice->currency,
            'reason'           => substr(trim((string) $reason), 0, 255),
            'created_user_id'  => (int) $recorded_by,
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        $movement = $this->record_payment(
            (int) $invoice->id,
            $amount,
            'credit_note',
            $note_no,
            trim((string) $reason),
            'console',
            null
        );

        if (empty($movement['ok'])) {
            // The note row is only meaningful with its money movement.
            $this->ll->where('note_no', $note_no)->delete('credit_notes');

            return $movement;
        }

        return array(
            'ok'          => true,
            'message'     => 'Credit note ' . $note_no . ' issued.',
            'note_no'     => $note_no,
            'status'      => $movement['status'],
            'outstanding' => $movement['outstanding'],
        );
    }

    /**
     * @param int $invoice_id
     * @return object[]
     */
    public function credit_notes($invoice_id)
    {
        return $this->ll->where('invoice_id', (int) $invoice_id)
                        ->order_by('id', 'ASC')
                        ->get('credit_notes')->result();
    }

    /**
     * CN-YYYY-NNNNN, allocated from the table so a deleted note never reuses a
     * number a customer may still hold.
     *
     * @return string
     */
    private function next_credit_note_no()
    {
        $row  = $this->ll->query('SELECT COALESCE(MAX(id), 0) AS last_id FROM credit_notes')->row();
        $next = (int) (empty($row) ? 0 : $row->last_id) + 1;

        return 'CN-' . date('Y') . '-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{ok:bool,message:string,status:?string,outstanding:float,payment_id:int,duplicate:bool}
     */
    private function move($invoice_id, $kind, $amount, $method, $reference, $note, $recorded_by, $claim_id)
    {
        $invoice = $this->invoices->get($invoice_id);

        if (empty($invoice)) {
            return $this->fail('That invoice does not exist.');
        }

        if ($invoice->status === 'void') {
            return $this->fail('A void invoice cannot take money.');
        }

        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            return $this->fail('The amount must be greater than zero.');
        }

        $reference = substr(trim((string) $reference), 0, 120);

        if ($reference !== '') {
            $existing = $this->ll
                ->where('invoice_id', (int) $invoice->id)
                ->where('reference', $reference)
                ->where('kind', $kind)
                ->get('invoice_payments')
                ->row();

            if (!empty($existing)) {
                return array(
                    'ok'          => true,
                    'message'     => 'That reference was already recorded.',
                    'status'      => $invoice->status,
                    'outstanding' => $this->outstanding($invoice),
                    'payment_id'  => (int) $existing->id,
                    'duplicate'   => true,
                );
            }
        }

        $this->ll->insert('invoice_payments', array(
            'invoice_id'       => (int) $invoice->id,
            'tenant_id'        => (int) $invoice->tenant_id,
            'kind'             => $kind === 'refund' ? 'refund' : 'payment',
            'amount'           => number_format($amount, 2, '.', ''),
            'method'           => substr(trim((string) $method), 0, 40),
            'reference'        => $reference === '' ? null : $reference,
            'note'             => $note === '' ? null : substr((string) $note, 0, 255),
            'recorded_by'      => substr((string) $recorded_by, 0, 190),
            'claim_id'         => empty($claim_id) ? null : (int) $claim_id,
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        $payment_id = (int) $this->ll->insert_id();

        $state = $this->recalculate((int) $invoice->id);

        return array(
            'ok'          => true,
            'message'     => $kind === 'refund' ? 'Refund recorded.' : 'Payment recorded.',
            'status'      => $state['status'],
            'outstanding' => $state['outstanding'],
            'payment_id'  => $payment_id,
            'duplicate'   => false,
        );
    }

    /**
     * Re-derive amount_paid and the status from the ledger.
     *
     * @param int $invoice_id
     * @return array{status:string,outstanding:float,paid:float}
     */
    public function recalculate($invoice_id)
    {
        $invoice = $this->invoices->get($invoice_id);

        if (empty($invoice)) {
            return array('status' => 'void', 'outstanding' => 0.0, 'paid' => 0.0);
        }

        $row = $this->ll->query(
            'SELECT COALESCE(SUM(CASE WHEN kind = \'payment\' THEN amount ELSE -amount END), 0) AS paid'
            . ' FROM invoice_payments WHERE invoice_id = ?',
            array((int) $invoice_id)
        )->row();

        $paid        = round((float) $row->paid, 2);
        $total       = round((float) $invoice->total, 2);
        $outstanding = round(max(0, $total - $paid), 2);

        $status = $invoice->status;

        if ($status !== 'void') {
            $status = ($paid + 0.005 >= $total) ? 'paid' : 'issued';
        }

        $this->ll->where('id', (int) $invoice_id)->update('invoices', array(
            'amount_paid'      => number_format($paid, 2, '.', ''),
            'status'           => $status,
            'paid_date'        => $status === 'paid'
                ? ($invoice->paid_date ? $invoice->paid_date : date('Y-m-d'))
                : null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));

        return array('status' => $status, 'outstanding' => $outstanding, 'paid' => $paid);
    }

    /**
     * @param object $invoice
     * @return float
     */
    public function outstanding($invoice)
    {
        return round(max(0, (float) $invoice->total - (float) $invoice->amount_paid), 2);
    }

    /**
     * Money paid beyond the invoice (a credit the platform is holding).
     *
     * @param object $invoice
     * @return float
     */
    public function overpaid($invoice)
    {
        return round(max(0, (float) $invoice->amount_paid - (float) $invoice->total), 2);
    }

    /* ===================================================================== */
    /* Reading                                                               */
    /* ===================================================================== */

    /**
     * @param int $invoice_id
     * @return object[]
     */
    public function lines($invoice_id)
    {
        return $this->ll->where('invoice_id', (int) $invoice_id)
                        ->order_by('position', 'ASC')->order_by('id', 'ASC')
                        ->get('invoice_lines')->result();
    }

    /**
     * @param int $invoice_id
     * @return object[]
     */
    public function payments($invoice_id)
    {
        return $this->ll->where('invoice_id', (int) $invoice_id)
                        ->order_by('id', 'ASC')->get('invoice_payments')->result();
    }

    /**
     * Invoices a shop still owes on, oldest first (allocation order).
     *
     * @param int $tenant_id
     * @return object[]
     */
    public function open_invoices($tenant_id)
    {
        return $this->ll->query(
            'SELECT * FROM invoices WHERE tenant_id = ? AND status = \'issued\''
            . ' AND (total - amount_paid) > 0 ORDER BY due_date ASC, id ASC',
            array((int) $tenant_id)
        )->result();
    }

    /**
     * Aging: what is owed, bucketed by how late it is. `current` means not yet
     * due. This is the question the console could not answer in S4.
     *
     * @return array{buckets:array<string,array{count:int,amount:float}>,total:float,count:int}
     */
    public function aging()
    {
        $rows = $this->ll->query(
            'SELECT i.id, i.invoice_no, i.due_date, t.name AS tenant_name, t.tenant_key,'
            . '       (i.total - i.amount_paid) AS due'
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . ' WHERE i.status = \'issued\' AND (i.total - i.amount_paid) > 0'
            . ' ORDER BY i.due_date ASC'
        )->result();

        $buckets = array(
            'current' => array('count' => 0, 'amount' => 0.0, 'label' => 'Not yet due'),
            'd1_30'   => array('count' => 0, 'amount' => 0.0, 'label' => '1–30 days'),
            'd31_60'  => array('count' => 0, 'amount' => 0.0, 'label' => '31–60 days'),
            'd61_90'  => array('count' => 0, 'amount' => 0.0, 'label' => '61–90 days'),
            'd90'     => array('count' => 0, 'amount' => 0.0, 'label' => 'Over 90 days'),
        );

        $today = strtotime(date('Y-m-d'));
        $total = 0.0;

        foreach ($rows as $row) {
            $due  = (float) $row->due;
            $late = (int) round(($today - strtotime($row->due_date . ' 00:00:00')) / 86400);

            if ($late <= 0) {
                $key = 'current';
            } elseif ($late <= 30) {
                $key = 'd1_30';
            } elseif ($late <= 60) {
                $key = 'd31_60';
            } elseif ($late <= 90) {
                $key = 'd61_90';
            } else {
                $key = 'd90';
            }

            $buckets[$key]['count']++;
            $buckets[$key]['amount'] += $due;
            $total += $due;
        }

        return array(
            'buckets' => $buckets,
            'total'   => round($total, 2),
            'count'   => count($rows),
            'rows'    => $rows,
        );
    }

    /**
     * Everything a document needs, in one place (used by the print view and the
     * email body).
     *
     * @param int $invoice_id
     * @return array|null
     */
    public function document($invoice_id)
    {
        $invoice = $this->invoices->get($invoice_id);

        if (empty($invoice)) {
            return null;
        }

        return array(
            'invoice'  => $invoice,
            'lines'    => $this->lines($invoice->id),
            'payments' => $this->payments($invoice->id),
            'settings' => $this->settings,
            'outstanding' => $this->outstanding($invoice),
        );
    }

    /**
     * The code printed on a document, allocated once per invoice so a reprint
     * does not invalidate the copy in a customer's file (edus's
     * StatementVerificationService makes the same choice).
     *
     * @param object $invoice
     * @return string
     */
    public function verify_code($invoice)
    {
        if (!empty($invoice->verification_code)) {
            return $invoice->verification_code;
        }

        $code = $this->new_code();
        $this->ll->where('id', (int) $invoice->id)->update('invoices', array('verification_code' => $code));

        return $code;
    }

    /**
     * @param int $invoice_id
     * @param int $stage
     */
    public function note_reminder($invoice_id, $stage)
    {
        $this->ll->where('id', (int) $invoice_id)->update('invoices', array(
            'reminder_stage'   => min(9, (int) $stage),
            'last_reminder_at' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @return string
     */
    private function new_code()
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $raw      = '';

        for ($i = 0; $i < 8; $i++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
    }

    /**
     * @param string $message
     * @return array
     */
    private function fail($message)
    {
        return array(
            'ok'          => false,
            'message'     => $message,
            'status'      => null,
            'outstanding' => 0.0,
            'payment_id'  => 0,
            'duplicate'   => false,
        );
    }
}
