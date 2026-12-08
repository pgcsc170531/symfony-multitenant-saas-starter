<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Platform invoices (landlord tier).
 *
 * Invoice-first billing (MULTITENANT.md §10): the normal payment is a bank
 * transfer, recorded by an operator with its reference. Nothing is deleted:
 * a mistake is voided, which keeps the number used, and every change is in the
 * audit trail.
 *
 * Stage S4.
 */
class Invoice_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * @param string $q         tenant name/key or invoice number
     * @param string $status    ''|issued|paid|void
     * @param int    $tenant_id 0 = all
     * @return object[]
     */
    public function search($q = '', $status = '', $tenant_id = 0)
    {
        $sql = 'SELECT i.*, t.name AS tenant_name, t.tenant_key'
             . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
             . ' WHERE 1 = 1';

        $params = array();

        if ($q !== '') {
            $sql .= ' AND (i.invoice_no LIKE ? OR t.name LIKE ? OR t.tenant_key LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($status !== '') {
            $sql .= ' AND i.status = ?';
            $params[] = $status;
        }

        if ($tenant_id > 0) {
            $sql .= ' AND i.tenant_id = ?';
            $params[] = (int) $tenant_id;
        }

        $sql .= ' ORDER BY i.issued_date DESC, i.id DESC';

        return $this->ll->query($sql, $params)->result();
    }

    /**
     * @param int $tenant_id
     * @return object[]
     */
    public function for_tenant($tenant_id)
    {
        return $this->search('', '', (int) $tenant_id);
    }

    /**
     * @param int $id
     * @return object|null
     */
    public function get($id)
    {
        $sql = 'SELECT i.*, t.name AS tenant_name, t.tenant_key'
             . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
             . ' WHERE i.id = ? LIMIT 1';

        return $this->ll->query($sql, array((int) $id))->row();
    }

    /**
     * Create an invoice. The number is derived from the row id, so it is
     * gapless and never collides: the row is inserted with a temporary unique
     * value and renamed immediately (single statement each, no race window a
     * second operator can hit with the same number).
     *
     * The amounts are STORED, not derived: an issued invoice is a document, so
     * a later VAT-rate change must not rewrite one that was already sent.
     * The status vocabulary is `issued | paid | void` (PaySync reference);
     * "overdue" is a display state computed from `due_date` + `issued`, never a
     * second database truth.
     *
     * @param array $data tenant_id, subscription_id, subtotal, vat, total,
     *                    currency, issued_date, due_date, period_start,
     *                    period_end, note, created_user_id
     * @return int invoice id
     */
    public function create(array $data)
    {
        $now       = date('Y-m-d H:i:s');
        $subtotal  = number_format((float) $data['subtotal'], 2, '.', '');
        $vat       = isset($data['vat']) ? number_format((float) $data['vat'], 2, '.', '') : '0.00';
        $total     = isset($data['total'])
            ? number_format((float) $data['total'], 2, '.', '')
            : number_format((float) $data['subtotal'] + (float) $vat, 2, '.', '');

        $this->ll->insert('invoices', array(
            'tenant_id'        => (int) $data['tenant_id'],
            'subscription_id'  => empty($data['subscription_id']) ? null : (int) $data['subscription_id'],
            'invoice_no'       => 'TMP-' . str_replace('.', '', uniqid('', true)),
            'subtotal'         => $subtotal,
            'vat'              => $vat,
            'total'            => $total,
            'currency'         => empty($data['currency']) ? 'NGN' : $data['currency'],
            'issued_date'      => $data['issued_date'],
            'due_date'         => $data['due_date'],
            'period_start'     => empty($data['period_start']) ? null : $data['period_start'],
            'period_end'       => empty($data['period_end']) ? null : $data['period_end'],
            'status'           => 'issued',
            'payment_method'   => 'bank_transfer',
            'note'             => isset($data['note']) ? $data['note'] : '',
            'created_user_id'  => (int) $data['created_user_id'],
            'created_datetime' => $now,
        ));

        $id = (int) $this->ll->insert_id();

        $this->ll->where('id', $id)->update('invoices', array(
            'invoice_no' => 'INV-' . date('Y') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT),
        ));

        return $id;
    }

    /**
     * Record a bank transfer. A reference is mandatory: without it the payment
     * cannot be reconciled with a bank statement, and MULTITENANT.md §7 makes
     * that a rule rather than a suggestion.
     *
     * This only flips the invoice; starting the paid period is
     * `PlatformBilling::settle()`, because a period that starts here would be
     * extended twice the day a second settlement path (S8) is added.
     *
     * @param int    $id
     * @param string $reference
     * @param string $paid_date  Y-m-d
     * @param string $method
     * @return bool
     */
    public function mark_paid($id, $reference, $paid_date, $method = 'bank_transfer')
    {
        $invoice = $this->get($id);

        if (empty($invoice) || $invoice->status !== 'issued') {
            return false;
        }

        $this->ll->where('id', (int) $id)->update('invoices', array(
            'status'            => 'paid',
            'paid_date'         => $paid_date,
            'payment_reference' => $reference,
            'payment_method'    => $method,
            'updated_datetime'  => date('Y-m-d H:i:s'),
        ));

        return true;
    }

    /**
     * @param int $id
     * @return bool false when the invoice does not exist or is already paid
     */
    public function void($id)
    {
        $invoice = $this->get($id);

        if (empty($invoice) || $invoice->status !== 'issued') {
            return false;
        }

        $this->ll->where('id', (int) $id)->update('invoices', array(
            'status'           => 'void',
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));

        return true;
    }

    /**
     * @param int $tenant_id
     * @return object|null the tenant's open invoice, if any
     */
    public function open_for_tenant($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->where('status', 'issued')
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('invoices')
            ->row();
    }

    /**
     * True when this subscription period has already been billed (paid or
     * unpaid). A void invoice does not count, so it can be re-issued.
     *
     * @param int $subscription_id
     * @return bool
     */
    public function is_billed($subscription_id)
    {
        return (int) $this->ll
            ->where('subscription_id', (int) $subscription_id)
            ->where_in('status', array('issued', 'paid'))
            ->count_all_results('invoices') > 0;
    }

    /**
     * Attach an invoice to the agreement it belongs to. Used when money arrives
     * on an invoice that was raised outside `sell_period()` (manual or
     * imported), so a paid invoice can never point at no period.
     *
     * @param int $invoice_id
     * @param int $subscription_id
     * @return void
     */
    public function link_subscription($invoice_id, $subscription_id)
    {
        $this->ll->where('id', (int) $invoice_id)->update('invoices', array(
            'subscription_id'  => (int) $subscription_id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Remember what the gateway charged for taking this payment. Informational:
     * the invoice total is a document and does not move.
     *
     * @param int   $invoice_id
     * @param float $fee
     * @return void
     */
    public function record_gateway_fee($invoice_id, $fee)
    {
        $this->ll->where('id', (int) $invoice_id)->update('invoices', array(
            'gateway_fee'      => number_format(round((float) $fee, 2), 2, '.', ''),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Dashboard figures. `issued` is money still owed; "overdue" is derived in
     * the view from `due_date`, so there is one authoritative state per row.
     *
     * @return array{unpaid_count:int, unpaid_amount:float, paid_month:float}
     */
    public function totals()
    {
        $unpaid = $this->ll
            ->select('COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount', false)
            ->where('status', 'issued')
            ->get('invoices')
            ->row();

        $paid = $this->ll
            ->select('COALESCE(SUM(total), 0) AS amount', false)
            ->where('status', 'paid')
            ->where('paid_date >=', date('Y-m-01'))
            ->get('invoices')
            ->row();

        return array(
            'unpaid_count'  => empty($unpaid) ? 0 : (int) $unpaid->total,
            'unpaid_amount' => empty($unpaid) ? 0.0 : (float) $unpaid->amount,
            'paid_month'    => empty($paid) ? 0.0 : (float) $paid->amount,
        );
    }
}
