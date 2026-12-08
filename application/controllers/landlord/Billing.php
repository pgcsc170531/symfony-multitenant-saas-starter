<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';
require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';
require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
require_once APPPATH . 'libraries/Tenancy/Dunning.php';
require_once APPPATH . 'libraries/Tenancy/Paystack.php';

/**
 * Billing settings and collections (landlord tier, stage S9).
 *
 * Three jobs on one screen, because they are one conversation:
 *   • the commercial rules (due days, grace, VAT, trial length);
 *   • the paper (company identity and bank details printed on every invoice);
 *   • the ladder (what is owed and how old it is, and the reminders).
 *
 * Secrets are NOT here: the Paystack keys are environment variables, and this
 * page only reports which mode the deployment is in, so a test key in
 * production is visible instead of silent.
 *
 *   GET  landlord/billing
 *   POST landlord/billing/save      settings (JSON)
 *   POST landlord/billing/dunning   dry or live reminder run (JSON)
 */
class Billing extends Landlord_Controller
{
    public function index()
    {
        require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
        require_once APPPATH . 'libraries/Tenancy/Dunning.php';

        $settings = new BillingSettings();
        $billing  = new BillingInvoice();
        $gateway  = new Paystack();
        $dunning  = new Dunning();

        $notices = $this->ll->query(
            'SELECT n.*, t.name AS business, t.tenant_key'
            . ' FROM billing_notices n LEFT JOIN tenants t ON t.id = n.tenant_id'
            . ' ORDER BY n.id DESC LIMIT 40'
        )->result();

        $data = array(
            'page'      => 'billing',
            'operator'  => $this->ll_user,
            'values'    => $settings->all(),
            'aging'     => $billing->aging(),
            'notices'   => $notices,
            'gateway'   => array(
                'enabled' => $gateway->enabled(),
                'mode'    => $gateway->key_mode(),
            ),
            'dunning'   => array(
                'enabled'   => $settings->flag('reminders_enabled'),
                'transport' => $dunning->transport_ready(),
            ),
            'bank_lines' => $settings->bank_lines(),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/billing/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    public function save()
    {
        $this->post_only();

        $settings = new BillingSettings();
        $input    = $this->input->post();

        if (empty($input)) {
            $input = api_input('settings');

            if (!is_array($input)) {
                $input = array();
            }
        }

        $result = $settings->save(is_array($input) ? $input : array());

        if ($result['ok']) {
            $this->audit('billing.settings_saved', 'platform', 0, $result['message']);
        }

        $this->respond($result['ok'], $result['message']);
    }

    public function dunning()
    {
        $this->post_only();

        $mode = strtolower(trim((string) api_input('mode')));
        $dry  = ($mode !== 'live');

        $dunning = new Dunning();
        $report  = $dunning->run($dry);

        if (!$report['enabled']) {
            $this->respond(false, 'Reminders are switched off in the settings below.', $report);
        }

        if (!$dry) {
            $this->audit('billing.dunning_run', 'platform', 0,
                $report['counts']['renewal'] . ' renewal and ' . $report['counts']['chase'] . ' chase notice(s)');
        }

        $this->respond(true,
            $dry
                ? 'Dry run: ' . count($report['actions']) . ' notice(s) would be sent.'
                : $report['counts']['renewal'] . ' renewal + ' . $report['counts']['chase'] . ' chase notice(s) sent, '
                  . $report['counts']['skipped'] . ' skipped.',
            $report);
    }

    private function post_only()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This action must be sent as a POST request.');
        }
    }
}
