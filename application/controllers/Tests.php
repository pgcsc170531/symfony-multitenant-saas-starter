<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Money-path tests (CLI only).
 *
 *   php index.php tests all
 *   php index.php tests billing
 *   php index.php tests schema
 *
 * Why a controller and not PHPUnit: this is CodeIgniter 3 with a bundled
 * `system/`, and the code under test is the billing service — it needs the
 * models, the settings table and the registry connection to mean anything. A
 * CLI request gives all three with no extra bootstrap, and `docker compose exec
 * app php index.php …` is the same command in development and in CI.
 *
 * Nothing here touches a real business: every row is written against a
 * throwaway tenant (`zz-test-…`) and deleted at the end, pass or fail.
 */
class Tests extends CI_Controller
{
    /** @var CI_DB_driver */
    private $ll;

    /** @var int */
    private $tenant_id = 0;

    /** @var string */
    private $tenant_key = '';

    /** @var int */
    private $passed = 0;

    /** @var array */
    private $failures = array();

    public function __construct()
    {
        parent::__construct();

        if (!is_cli()) {
            show_404();
        }

        $this->ll = $this->load->database('landlord', true);
    }

    /* ===================================================================== */

    public function index()
    {
        $this->all();
    }

    public function all()
    {
        $this->billing();
        $this->schema();

        echo "\n";
        printf("%d passed, %d failed\n", $this->passed, count($this->failures));

        foreach ($this->failures as $failure) {
            echo "  FAIL  " . $failure . "\n";
        }

        exit(empty($this->failures) ? 0 : 1);
    }

    /**
     * The ledger rules: an invoice is paid when the money says so, a reference
     * cannot be banked twice, a credit cannot exceed what is owed, and a credit
     * that covers the balance starts the term exactly like a transfer.
     */
    public function billing()
    {
        require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
        require_once APPPATH . 'libraries/Tenancy/PlatformBilling.php';

        $this->load->model('landlord/Tenant_model', 'tenants');
        $this->load->model('landlord/Invoice_model', 'invoices');
        $this->load->model('landlord/Subscription_model', 'subscriptions');

        $this->scratch_tenant();

        $billing  = new BillingInvoice();
        $platform = new PlatformBilling();

        $plan = $this->ll->where('id', 2)->get('plans')->row();

        if (empty($plan)) {
            $this->fail('billing', 'The Standard plan (id 2) is missing — load sql/landlord_schema.sql first.');

            return;
        }

        $tenant = $this->tenants->get($this->tenant_id);

        $invoice_id = $this->create_invoice($billing, 1000.00);

        $this->check('billing', 'an issued invoice owes its total', $invoice_id > 0);

        $invoice = $this->invoices->get($invoice_id);
        $this->check('billing', 'outstanding = total before any payment', abs($billing->outstanding($invoice) - 1000.00) < 0.005, $billing->outstanding($invoice));

        $part = $billing->record_payment($invoice_id, 400.00, 'bank_transfer', 'TEST-PART-1', '', 'test', null);
        $invoice = $this->invoices->get($invoice_id);

        $this->check('billing', 'a part payment leaves the invoice issued', $invoice->status === 'issued', $invoice->status);
        $this->check('billing', 'amount_paid follows the ledger', abs((float) $invoice->amount_paid - 400.00) < 0.005, $invoice->amount_paid);
        $this->check('billing', 'outstanding shrinks by the payment', abs($billing->outstanding($invoice) - 600.00) < 0.005, $billing->outstanding($invoice));

        $again = $billing->record_payment($invoice_id, 400.00, 'bank_transfer', 'TEST-PART-1', '', 'test', null);
        $invoice = $this->invoices->get($invoice_id);

        $this->check('billing', 'the same reference is not banked twice', !empty($again['duplicate']));
        $this->check('billing', 'a duplicate leaves amount_paid alone', abs((float) $invoice->amount_paid - 400.00) < 0.005, $invoice->amount_paid);

        $billing->record_payment($invoice_id, 600.00, 'bank_transfer', 'TEST-PART-2', '', 'test', null);
        $invoice = $this->invoices->get($invoice_id);

        $this->check('billing', 'the invoice is paid when the ledger covers it', $invoice->status === 'paid', $invoice->status);
        $this->check('billing', 'a paid invoice owes nothing', $billing->outstanding($invoice) < 0.005, $billing->outstanding($invoice));

        $over = $billing->issue_credit_note($invoice_id, 100.00, 'too much', 0);
        $this->check('billing', 'a credit cannot be issued against a settled invoice', empty($over['ok']));

        $second = $this->create_invoice($billing, 500.00);
        $note   = $billing->issue_credit_note($second, 200.00, 'goodwill', 0);
        $inv2   = $this->invoices->get($second);

        $this->check('billing', 'a credit note is numbered', !empty($note['ok']) && preg_match('/^CN-\d{4}-\d{5}$/', $note['note_no']), isset($note['note_no']) ? $note['note_no'] : '');
        $this->check('billing', 'a credit reduces what is owed', abs($billing->outstanding($inv2) - 300.00) < 0.005, $billing->outstanding($inv2));
        $this->check('billing', 'the invoice document total is untouched', abs((float) $inv2->total - 500.00) < 0.005, $inv2->total);

        $too_much = $billing->issue_credit_note($second, 999.00, 'over', 0);
        $this->check('billing', 'a credit cannot exceed the balance', empty($too_much['ok']));

        // A credit that covers the balance is money: the term must start.
        $sub_id = $this->subscriptions->open_agreement($tenant->id, $plan, 'monthly', 'test');
        $this->ll->where('id', $second)->update('invoices', array('subscription_id' => $sub_id));

        $settled = $platform->apply_credit($second, 300.00, 'settles the rest', 0, date('Y-m-d'));
        $inv2    = $this->invoices->get($second);
        $sub     = $this->ll->where('id', $sub_id)->get('subscriptions')->row();

        $this->check('billing', 'a covering credit settles the invoice', $inv2->status === 'paid', $inv2->status);
        $this->check('billing', 'a covering credit starts the paid term', !empty($sub->period_end), isset($sub->period_end) ? $sub->period_end : 'none');
        $this->check('billing', 'the settlement reports the period end', !empty($settled['period_end']));

        // The anchor rule: a term never begins before the day the invoice buys.
        $future = date('Y-m-d', strtotime('+10 days'));
        $anchor = $this->subscriptions->open_agreement($tenant->id, $plan, 'monthly', 'test anchor');
        $this->subscriptions->settle_period($anchor, date('Y-m-d'), $future);
        $row = $this->ll->where('id', $anchor)->get('subscriptions')->row();

        $this->check('billing', 'a paid term starts on the invoiced day, not today', $row->period_start === $future, $row->period_start);

        $this->cleanup();
    }

    /**
     * The migration guard: the statements that cost us a business's identity
     * must be refused before they run.
     */
    public function schema()
    {
        require_once APPPATH . 'libraries/Tenancy/TenantSchema.php';

        $schema = new TenantSchema();

        $this->check('schema', 'DROP TABLE site_setting is refused', $schema->wouldDestroy('DROP TABLE `site_setting`;') === 'site_setting');
        $this->check('schema', 'TRUNCATE users is refused', $schema->wouldDestroy('TRUNCATE TABLE users;') === 'users');
        $this->check('schema', 'a buried DROP is still found', $schema->wouldDestroy("INSERT INTO x VALUES (1);\nDROP TABLE products;") === 'products');
        $this->check('schema', 'an additive ALTER is allowed', $schema->wouldDestroy('ALTER TABLE products ADD COLUMN foo INT NULL;') === null);
        $this->check('schema', 'DROP TABLE on a non-protected table is allowed', $schema->wouldDestroy('DROP TABLE temp_import;') === null);
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    private function scratch_tenant()
    {
        $this->tenant_key = 'zz-test-' . substr(md5((string) microtime(true)), 0, 8);

        $this->tenant_id = $this->tenants->create(array(
            'tenant_key'    => $this->tenant_key,
            'name'          => 'Automated test business',
            'db_name'       => 'sp_' . str_replace('-', '_', $this->tenant_key),
            'plan_id'       => 2,
            'contact_name'  => 'Test',
            'contact_email' => 'test@example.invalid',
            'contact_phone' => '',
            'notes'         => 'Created by php index.php tests — safe to delete',
        ));
    }

    private function create_invoice($billing, $amount)
    {
        $created = $billing->create(array(
            'tenant_id'       => $this->tenant_id,
            'currency'        => 'NGN',
            'issued_date'     => date('Y-m-d'),
            'period_start'    => date('Y-m-d'),
            'period_end'      => date('Y-m-d', strtotime('+29 days')),
            'note'            => 'Automated test invoice',
            'created_user_id' => 0,
        ), array(
            array('description' => 'Plan test — monthly', 'quantity' => 1, 'unit_price' => (float) $amount),
        ));

        return empty($created['ok']) ? 0 : (int) $created['id'];
    }

    private function cleanup()
    {
        // The runtime account deliberately has NO delete grant on registry
        // tables: a paid invoice cannot be erased by whoever is on shift. The
        // suite honours that instead of widening it — when deletes are not
        // granted the scratch rows stay, and `tools/purge-test-tenants.sh`
        // (root, outside the request path) removes them.
        if (!$this->canDelete()) {
            echo "\n  note  registry deletes are not granted to the runtime user;"
               . " scratch tenant {$this->tenant_key} left behind."
               . " Run tools/purge-test-tenants.sh to remove it.\n";

            return;
        }

        $ids = array();

        foreach ($this->ll->where('tenant_id', $this->tenant_id)->get('invoices')->result() as $row) {
            $ids[] = (int) $row->id;
        }

        if (!empty($ids)) {
            $this->ll->where_in('invoice_id', $ids)->delete('invoice_lines');
            $this->ll->where_in('invoice_id', $ids)->delete('invoice_payments');
            $this->ll->where_in('invoice_id', $ids)->delete('credit_notes');
        }

        $this->ll->where('tenant_id', $this->tenant_id)->delete('invoices');
        $this->ll->where('tenant_id', $this->tenant_id)->delete('subscriptions');
        $this->ll->where('id', $this->tenant_id)->delete('tenants');
    }

    /**
     * @return bool
     */
    private function canDelete()
    {
        $row = $this->ll->query(
            'SELECT COUNT(*) AS n FROM information_schema.TABLE_PRIVILEGES'
            . ' WHERE TABLE_SCHEMA = \'sp_landlord\' AND TABLE_NAME = \'invoice_lines\''
            . ' AND PRIVILEGE_TYPE = \'DELETE\''
            . ' AND GRANTEE LIKE ?',
            array('%' . $this->ll->username . '%')
        )->row();

        return !empty($row) && (int) $row->n > 0;
    }

    private function check($group, $label, $passed, $actual = null)
    {
        if ($passed) {
            $this->passed++;
            echo "  ok    {$group}: {$label}\n";

            return;
        }

        $detail = $actual === null ? '' : ' (got: ' . (is_scalar($actual) ? $actual : json_encode($actual)) . ')';
        $this->failures[] = "{$group}: {$label}{$detail}";
        echo "  FAIL  {$group}: {$label}{$detail}\n";
    }

    private function fail($group, $label)
    {
        $this->failures[] = "{$group}: {$label}";
        echo "  FAIL  {$group}: {$label}\n";
    }
}
